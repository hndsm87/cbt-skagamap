<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureExamBrowser;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class StudentPortalController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $student = $user?->student;
        $highlightCode = strtoupper(trim((string) $request->query('code', '')));

        $allMandiri = ExamPackage::query()
            ->with([
                'mapel:skagamap_id,nama_mapel',
                'creator:id,name',
                'questionBanks' => fn ($q) => $q->withCount('questions'),
            ])
            ->where('is_active', true)
            ->where('schedule_mode', ExamPackage::SCHEDULE_MANDIRI)
            ->latest('id')
            ->get();

        $eligiblePackages = $allMandiri
            ->filter(fn (ExamPackage $pkg): bool => $pkg->allowsStudent($student))
            ->values();

        $attemptsByPackage = $user
            ? ExamAttempt::query()
                ->where('user_id', $user->id)
                ->whereIn('exam_package_id', $eligiblePackages->pluck('id')->all())
                ->where('status', '!=', ExamAttempt::STATUS_RESET)
                ->latest('id')
                ->get()
                ->unique('exam_package_id')
                ->keyBy('exam_package_id')
            : collect();

        $unlockedSession = (array) $request->session()->get('cbt_unlocked_mandiri_tokens', []);
        $client = EnsureExamBrowser::detectClient($request);
        $enforceGlobalBrowser = (bool) config('exam.enforce_browser_check', true);

        $items = $eligiblePackages->map(function (ExamPackage $pkg) use ($attemptsByPackage, $unlockedSession, $client, $enforceGlobalBrowser): array {
            $attempt = $attemptsByPackage->get($pkg->id);
            $windowStatus = $pkg->scheduleWindowStatus();
            $expectedHash = hash('sha256', mb_strtolower(trim((string) $pkg->access_token)));
            $isUnlocked = ! $pkg->requiresAccessToken()
                || (isset($unlockedSession[$pkg->id]) && hash_equals((string) $unlockedSession[$pkg->id], $expectedHash));
            $browserBlocked = $pkg->require_exam_browser && $enforceGlobalBrowser && ! $client['allowed'];

            return [
                'package' => $pkg,
                'attempt' => $attempt,
                'window_status' => $windowStatus,
                'is_unlocked' => $isUnlocked,
                'browser_blocked' => $browserBlocked,
            ];
        })->sortBy(function (array $item): int {
            if ($item['attempt'] && ! $item['attempt']->isFinished()) {
                return 0;
            }

            return match ($item['window_status']) {
                'open' => 1,
                'upcoming' => 2,
                default => 3,
            };
        })->values();

        return view('exam.portal', [
            'user' => $user,
            'student' => $student,
            'items' => $items,
            'highlightCode' => $highlightCode,
            'browserAllowed' => $client['allowed'] || ! $enforceGlobalBrowser,
        ]);
    }

    public function joinByCode(string $code): RedirectResponse
    {
        return redirect()->route('exam.portal', ['code' => strtoupper(trim($code))]);
    }

    public function unlock(Request $request, ExamPackage $examPackage): RedirectResponse|Response
    {
        if (! $examPackage->is_active || ! $examPackage->isMandiri()) {
            return redirect()
                ->route('exam.portal')
                ->with('error', 'Paket ujian mandiri tidak ditemukan atau sedang nonaktif.');
        }

        $user = $request->user();
        $student = $user?->student;

        if (! $examPackage->allowsStudent($student)) {
            return redirect()
                ->route('exam.portal')
                ->with('error', 'Akun Anda tidak termasuk target peserta ujian ini.');
        }

        $existingAttempt = $user
            ? ExamAttempt::query()
                ->where('exam_package_id', $examPackage->id)
                ->where('user_id', $user->id)
                ->where('status', '!=', ExamAttempt::STATUS_RESET)
                ->latest('id')
                ->first()
            : null;

        if (! $examPackage->isWithinScheduleWindow() && ! $existingAttempt) {
            $status = $examPackage->scheduleWindowStatus();
            $msg = $status === 'upcoming'
                ? 'Ujian ini belum dibuka. Jadwal dimulai pada '.$examPackage->starts_at?->format('d M Y H:i').' WITA.'
                : 'Waktu akses jadwal ujian mandiri ini telah berakhir.';

            return redirect()->route('exam.portal')->with('error', $msg);
        }

        if ($examPackage->require_exam_browser && config('exam.enforce_browser_check', true)) {
            $client = EnsureExamBrowser::detectClient($request);
            if (! $client['allowed']) {
                return response()->view('errors.403-exam-browser', [
                    'userAgent' => $client['user_agent'],
                    'requestedWith' => $client['requested_with'],
                    'isGeneralPortalApp' => $client['is_general_portal_app'],
                ], 403);
            }
        }

        if ($examPackage->requiresAccessToken()) {
            $request->validate([
                'token' => ['required', 'string', 'max:32'],
            ], [
                'token.required' => 'Masukkan token / password mandiri dari guru.',
            ]);

            if (! $examPackage->verifyAccessToken($request->input('token'))) {
                return back()
                    ->withInput()
                    ->with('error', 'Token / password mandiri tidak cocok untuk paket '.$examPackage->code.'.');
            }
        }

        $unlocked = (array) $request->session()->get('cbt_unlocked_mandiri_tokens', []);
        $unlocked[$examPackage->id] = hash('sha256', mb_strtolower(trim((string) $examPackage->access_token)));
        $request->session()->put('cbt_unlocked_mandiri_tokens', $unlocked);

        return redirect()->route('exam.entry', ['exam_package_id' => $examPackage->id]);
    }
}
