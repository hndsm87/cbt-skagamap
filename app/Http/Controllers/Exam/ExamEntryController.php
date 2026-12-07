<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Models\ExamPackage;
use App\Models\ExamSchedule;
use App\Services\ExamAttemptService;
use App\Services\ExamPackageResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExamEntryController extends Controller
{
    public function __invoke(
        Request $request,
        ExamPackageResolver $resolver,
        ExamAttemptService $attemptService,
    ): View|RedirectResponse {
        $user = $request->user();
        $student = $user?->student;

        if ($request->filled('exam_package_id')) {
            $package = ExamPackage::query()
                ->where('is_active', true)
                ->find($request->integer('exam_package_id'));

            if (! $package || ! $package->isMandiri()) {
                return redirect()
                    ->route('exam.portal')
                    ->with('error', 'Paket ujian mandiri tidak ditemukan.');
            }

            if (! $package->allowsStudent($student)) {
                return redirect()
                    ->route('exam.portal')
                    ->with('error', 'Akun Anda tidak terdaftar sebagai peserta ujian ini.');
            }

            $attempt = $user
                ? $attemptService->findActiveOrFinishedAttempt($package, $user)
                : null;

            if (! $package->isWithinScheduleWindow() && ! $attempt) {
                return redirect()
                    ->route('exam.portal')
                    ->with('error', 'Ujian mandiri ini berada di luar rentang waktu yang dijadwalkan guru.');
            }

            if ($package->requiresAccessToken() && ! ($attempt && $attempt->isFinished())) {
                $unlocked = (array) $request->session()->get('cbt_unlocked_mandiri_tokens', []);
                $expectedHash = hash('sha256', mb_strtolower(trim((string) $package->access_token)));

                if (! isset($unlocked[$package->id]) || ! hash_equals((string) $unlocked[$package->id], $expectedHash)) {
                    return redirect()
                        ->route('exam.portal', ['code' => $package->code])
                        ->with('error', 'Masukkan token / password mandiri dari guru untuk membuka ujian ini.');
                }
            }

            return view('exam.entry', [
                'user' => $user,
                'student' => $student,
                'examContext' => [],
                'schedule' => null,
                'package' => $package,
                'attempt' => $attempt,
                'isMandiriEntry' => true,
            ]);
        }

        $examContext = $request->session()->get('cbt_active_exam', []);

        $schedule = null;
        if (! empty($examContext['schedule_id'])) {
            $schedule = ExamSchedule::query()
                ->where('skagamap_schedule_id', (int) $examContext['schedule_id'])
                ->first();
        }

        $package = $resolver->resolveForStudentContext($examContext, $student);
        $attempt = ($package && $user)
            ? $attemptService->findActiveOrFinishedAttempt($package, $user)
            : null;

        return view('exam.entry', [
            'user' => $user,
            'student' => $student,
            'examContext' => $examContext,
            'schedule' => $schedule,
            'package' => $package,
            'attempt' => $attempt,
            'isMandiriEntry' => (bool) $package?->isMandiri(),
        ]);
    }
}
