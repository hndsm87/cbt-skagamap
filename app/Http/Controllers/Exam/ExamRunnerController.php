<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\Question;
use App\Services\ExamAttemptService;
use App\Services\ExamPackageResolver;
use App\Services\ExamScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class ExamRunnerController extends Controller
{
    public function __construct(
        protected ExamAttemptService $attemptService,
        protected ExamScoringService $scoringService,
        protected ExamPackageResolver $packageResolver,
    ) {}

    public function start(Request $request): RedirectResponse
    {
        $user = $request->user();
        $student = $user?->student;
        $examContext = (array) $request->session()->get('cbt_active_exam', []);

        $packageId = $request->integer('exam_package_id');
        $package = $packageId > 0
            ? ExamPackage::query()->where('is_active', true)->find($packageId)
            : $this->packageResolver->resolveForStudentContext($examContext, $student);

        if (! $package) {
            return redirect()
                ->route('exam.entry')
                ->with('error', 'Paket ujian aktif tidak ditemukan.');
        }

        if ($package->isMandiri()) {
            if (! $package->allowsStudent($student)) {
                return redirect()
                    ->route('exam.portal')
                    ->with('error', 'Akun Anda tidak termasuk target peserta ujian ini.');
            }

            $existingAttempt = $user
                ? $this->attemptService->findActiveOrFinishedAttempt($package, $user)
                : null;

            if (! $existingAttempt && ! $package->isWithinScheduleWindow()) {
                return redirect()
                    ->route('exam.portal')
                    ->with('error', 'Jadwal ujian mandiri ini belum dibuka atau sudah berakhir.');
            }

            if ($package->requiresAccessToken() && ! ($existingAttempt && $existingAttempt->isFinished())) {
                $unlocked = (array) $request->session()->get('cbt_unlocked_mandiri_tokens', []);
                $expectedHash = hash('sha256', mb_strtolower(trim((string) $package->access_token)));

                if (! isset($unlocked[$package->id]) || ! hash_equals((string) $unlocked[$package->id], $expectedHash)) {
                    return redirect()
                        ->route('exam.portal', ['code' => $package->code])
                        ->with('error', 'Masukkan token / password mandiri dari guru untuk memulai ujian.');
                }
            }

            $examContext = [];
        }

        $deviceToken = $this->resolveOrCreateDeviceToken($request);

        try {
            $attempt = $this->attemptService->startOrResume(
                package: $package,
                user: $user,
                student: $student,
                examContext: $examContext,
                deviceToken: $deviceToken,
                ipAddress: $request->ip(),
                userAgent: (string) $request->userAgent(),
            );
        } catch (RuntimeException $exception) {
            return redirect()
                ->route('exam.entry')
                ->with('error', $exception->getMessage());
        }

        if ($attempt->isFinished()) {
            return redirect()->route('exam.attempts.result', $attempt);
        }

        return redirect()->route('exam.attempts.show', $attempt);
    }

    public function show(Request $request, ExamAttempt $attempt): View|RedirectResponse
    {
        $this->authorizeAttemptOwner($request, $attempt);

        if ($attempt->isFinished()) {
            return redirect()->route('exam.attempts.result', $attempt);
        }

        if ($attempt->status === ExamAttempt::STATUS_RESET) {
            return redirect()->route('exam.entry')
                ->with('error', 'Sesi ujian Anda telah direset oleh proktor. Silakan mulai ulang.');
        }

        $deviceToken = $this->resolveOrCreateDeviceToken($request);
        if ($attempt->device_token !== null && $attempt->device_token !== '' && ! hash_equals($attempt->device_token, $deviceToken)) {
            return redirect()->route('exam.entry')
                ->with('error', 'Sesi ujian terkunci pada perangkat lain. Hubungi pengawas untuk reset perangkat.');
        }

        if (now()->greaterThan($attempt->ends_at->copy()->addSeconds(15))) {
            $this->scoringService->gradeAndFinalize($attempt, true);

            return redirect()->route('exam.attempts.result', $attempt);
        }

        $attempt->load(['package', 'student']);
        $payload = $this->attemptService->buildClientPayload($attempt);

        return view('exam.run', [
            'attempt' => $attempt,
            'package' => $attempt->package,
            'student' => $attempt->student,
            'user' => $request->user(),
            'examPayload' => $payload,
        ]);
    }

    public function saveAnswer(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $this->authorizeAttemptOwner($request, $attempt);

        if ($attempt->isFinished() || $attempt->status === ExamAttempt::STATUS_RESET) {
            return response()->json([
                'ok' => false,
                'finished' => true,
                'message' => 'Sesi ujian sudah berakhir.',
                'redirect_url' => route('exam.attempts.result', $attempt),
            ], 409);
        }

        if (now()->greaterThan($attempt->ends_at->copy()->addSeconds(30))) {
            $this->scoringService->gradeAndFinalize($attempt, true);

            return response()->json([
                'ok' => false,
                'finished' => true,
                'message' => 'Waktu ujian telah habis.',
                'redirect_url' => route('exam.attempts.result', $attempt),
            ], 409);
        }

        $validated = $request->validate([
            'question_id' => ['required', 'integer'],
            'answer' => ['nullable', 'array'],
            'is_doubtful' => ['nullable', 'boolean'],
        ]);

        try {
            $this->attemptService->saveSingleAnswer(
                attempt: $attempt,
                questionId: (int) $validated['question_id'],
                answerData: $validated['answer'] ?? null,
                isDoubtful: (bool) ($validated['is_doubtful'] ?? false),
            );
        } catch (RuntimeException $exception) {
            return response()->json([
                'ok' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'saved_at' => now()->format('H:i:s'),
            'remaining_seconds' => $attempt->remainingSeconds(),
        ]);
    }

    public function syncBatch(Request $request, ExamAttempt $attempt): JsonResponse
    {
        $this->authorizeAttemptOwner($request, $attempt);

        if ($attempt->isFinished() || $attempt->status === ExamAttempt::STATUS_RESET) {
            return response()->json([
                'ok' => false,
                'finished' => true,
                'redirect_url' => route('exam.attempts.result', $attempt),
            ], 409);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'max:200'],
            'items.*.question_id' => ['required', 'integer'],
            'items.*.answer' => ['nullable', 'array'],
            'items.*.is_doubtful' => ['nullable', 'boolean'],
        ]);

        $savedCount = $this->attemptService->saveBatchAnswers($attempt, $validated['items']);

        return response()->json([
            'ok' => true,
            'synced_count' => $savedCount,
            'saved_at' => now()->format('H:i:s'),
            'remaining_seconds' => $attempt->remainingSeconds(),
        ]);
    }

    public function submit(Request $request, ExamAttempt $attempt): JsonResponse|RedirectResponse
    {
        $this->authorizeAttemptOwner($request, $attempt);

        if ($attempt->status === ExamAttempt::STATUS_RESET) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'redirect_url' => route('exam.entry')], 409);
            }

            return redirect()->route('exam.entry');
        }

        $pendingItems = $request->input('pending_items');
        if (is_array($pendingItems) && $pendingItems !== [] && ! $attempt->isFinished()) {
            $this->attemptService->saveBatchAnswers($attempt, $pendingItems);
        }

        $timedOut = $request->boolean('timed_out')
            || now()->greaterThan($attempt->ends_at->copy()->addSeconds(5));

        $finalized = $this->scoringService->gradeAndFinalize($attempt, $timedOut);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'status' => $finalized->status,
                'redirect_url' => route('exam.attempts.result', $finalized),
            ]);
        }

        return redirect()->route('exam.attempts.result', $finalized);
    }

    public function result(Request $request, ExamAttempt $attempt): View|RedirectResponse
    {
        $this->authorizeAttemptOwner($request, $attempt);

        if (! $attempt->isFinished()) {
            return redirect()->route('exam.attempts.show', $attempt);
        }

        $attempt->load(['package', 'student', 'answers.question']);

        $totalQuestions = count((array) ($attempt->question_order ?? []));
        $answeredCount = $attempt->answers->filter(function ($ans): bool {
            $payload = (array) ($ans->answer ?? []);

            return ! empty($payload['selected']) || trim((string) ($payload['text'] ?? '')) !== '';
        })->count();

        $hasEssay = $attempt->answers->contains(
            fn ($ans): bool => $ans->question?->type === Question::TYPE_ESAI
        );

        return view('exam.result', [
            'attempt' => $attempt,
            'package' => $attempt->package,
            'student' => $attempt->student,
            'user' => $request->user(),
            'totalQuestions' => $totalQuestions,
            'answeredCount' => $answeredCount,
            'hasEssay' => $hasEssay,
        ]);
    }

    protected function authorizeAttemptOwner(Request $request, ExamAttempt $attempt): void
    {
        abort_unless((int) $attempt->user_id === (int) $request->user()?->id, 403, 'Anda tidak berhak mengakses sesi ujian ini.');
    }

    protected function resolveOrCreateDeviceToken(Request $request): string
    {
        $token = (string) ($request->session()->get('cbt_device_token')
            ?: $request->cookie('cbt_device_token', ''));

        if ($token === '') {
            $token = Str::random(48);
        }

        $request->session()->put('cbt_device_token', $token);
        Cookie::queue('cbt_device_token', $token, 60 * 24);

        return $token;
    }
}
