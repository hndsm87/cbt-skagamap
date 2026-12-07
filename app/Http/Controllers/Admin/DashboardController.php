<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamPackage;
use App\Models\ExamRoom;
use App\Models\ExamSchedule;
use App\Models\ExamSession;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\Student;
use App\Models\SyncLog;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\SkagamapApiClient;
use App\Services\SkagamapSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    public function index(Request $request, SkagamapApiClient $apiClient): View
    {
        $user = $request->user();
        $isSystemAdmin = $user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian']);
        $activeSession = ExamSession::query()->where('is_aktif', true)->latest('id')->first();

        if (! $isSystemAdmin) {
            $myBanksQuery = QuestionBank::query()->where('created_by', $user->id);
            $myBanksCount = (clone $myBanksQuery)->count();
            $myQuestionsCount = Question::query()
                ->whereIn('question_bank_id', (clone $myBanksQuery)->select('id'))
                ->count();

            $myPackages = ExamPackage::query()
                ->with(['mapel:skagamap_id,nama_mapel', 'questionBanks' => fn ($q) => $q->withCount('questions')])
                ->where('created_by', $user->id)
                ->latest('id')
                ->limit(8)
                ->get();

            $myPackagesCount = ExamPackage::query()->where('created_by', $user->id)->count();

            $myObserverSchedules = ExamSchedule::query()
                ->orderBy('exam_date')
                ->orderBy('start_time')
                ->get()
                ->filter(fn (ExamSchedule $s): bool => $s->hasObserver($user->skagamap_user_id))
                ->values();

            return view('admin.dashboard', [
                'isSystemAdmin' => false,
                'activeSession' => $activeSession,
                'teacherStats' => [
                    'banks' => $myBanksCount,
                    'questions' => $myQuestionsCount,
                    'packages' => $myPackagesCount,
                    'observer_schedules' => $myObserverSchedules->count(),
                ],
                'myPackages' => $myPackages,
                'myObserverSchedules' => $myObserverSchedules->take(10),
            ]);
        }

        $pingStatus = [
            'connected' => false,
            'server_time' => null,
            'cbt_enabled' => null,
            'active_session' => null,
            'error' => null,
        ];

        try {
            $ping = $apiClient->ping();
            $pingStatus = [
                'connected' => (bool) ($ping['ok'] ?? false),
                'server_time' => $ping['server_time'] ?? null,
                'cbt_enabled' => $ping['cbt_enabled'] ?? null,
                'active_session' => $ping['active_session'] ?? null,
                'error' => null,
            ];

            if (! app()->runningUnitTests() && array_key_exists('enforce_exam_browser_check', $ping) && is_bool($ping['enforce_exam_browser_check'])) {
                Cache::forever('cbt:override:enforce_exam_browser_check', $ping['enforce_exam_browser_check']);
                config(['exam.enforce_browser_check' => $ping['enforce_exam_browser_check']]);
            }
        } catch (Throwable $exception) {
            $pingStatus['error'] = $exception->getMessage();
        }

        $stats = [
            'tahun_ajarans' => TahunAjaran::count(),
            'exam_sessions' => ExamSession::count(),
            'jurusans' => Jurusan::count(),
            'kelas' => Kelas::count(),
            'mata_pelajarans' => MataPelajaran::count(),
            'exam_rooms' => ExamRoom::count(),
            'staff_users' => User::query()->where('is_active', true)->get()->filter(fn (User $u): bool => $u->isStaff())->count(),
            'students' => Student::count(),
            'exam_schedules' => ExamSchedule::count(),
        ];

        $recentSchedules = ExamSchedule::query()
            ->orderBy('exam_date')
            ->orderBy('start_time')
            ->limit(10)
            ->get();

        $observerIds = $recentSchedules
            ->flatMap(fn (ExamSchedule $s): array => (array) ($s->observer_user_ids ?? []))
            ->unique()
            ->values()
            ->all();

        $observerNamesById = $observerIds !== []
            ? User::query()->whereIn('skagamap_user_id', $observerIds)->pluck('name', 'skagamap_user_id')->all()
            : [];

        $recentSyncLogs = SyncLog::query()
            ->with('triggeredBy:id,name')
            ->latest('synced_at')
            ->limit(8)
            ->get();

        return view('admin.dashboard', [
            'isSystemAdmin' => true,
            'pingStatus' => $pingStatus,
            'activeSession' => $activeSession,
            'stats' => $stats,
            'recentSchedules' => $recentSchedules,
            'observerNamesById' => $observerNamesById,
            'recentSyncLogs' => $recentSyncLogs,
        ]);
    }

    public function sync(Request $request, SkagamapSyncService $syncService): RedirectResponse
    {
        abort_unless(
            $request->user()?->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian']),
            403,
            'Hanya superadmin, admin, panitia ujian, atau operator ujian yang dapat menjalankan sinkronisasi.'
        );

        $validated = $request->validate([
            'scope' => ['nullable', 'in:all,master,users,students,schedules'],
        ]);

        $scope = $validated['scope'] ?? 'all';

        try {
            $summary = $syncService->syncScope($scope, $request->user()?->id);
        } catch (Throwable $exception) {
            return back()->with('error', 'Sinkronisasi SkagaMap gagal: '.$exception->getMessage());
        }

        $details = collect($summary)
            ->map(fn (int $count, string $key): string => "{$key}: {$count}")
            ->implode(', ');

        return back()->with('success', "Sinkronisasi ({$scope}) berhasil — {$details}.");
    }
}
