<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptAnswer;
use App\Models\ExamPackage;
use App\Models\ExamRoom;
use App\Models\ExamSchedule;
use App\Models\Kelas;
use App\Models\Question;
use App\Models\Student;
use App\Models\User;
use App\Services\ExamAnalysisService;
use App\Services\ExamPackageResolver;
use App\Services\ExamScoringService;
use App\Services\XlsxExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MonitoringController extends Controller
{
    public function index(Request $request, ExamPackageResolver $packageResolver): View
    {
        $user = $request->user();
        $isGlobalProctor = $user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian']);

        $requestedMode = $request->query('mode');
        $packageId = $request->query('exam_package_id');
        $mode = $requestedMode ?: ($packageId ? 'packages' : 'room');

        if (! $requestedMode && ! $packageId && ! $request->query('schedule_id') && ! $request->query('kelas_id')) {
            $hasAccessibleSchedules = $isGlobalProctor
                ? ExamSchedule::query()->exists()
                : ExamSchedule::query()->get()->contains(
                    fn (ExamSchedule $s): bool => $s->hasObserver($user->skagamap_user_id)
                );

            if (! $hasAccessibleSchedules) {
                $mode = 'packages';
            }
        }

        if ($mode === 'packages') {
            return $this->renderPackagesMode($request, $user, $isGlobalProctor);
        }

        return $this->renderRoomMode($request, $user, $isGlobalProctor, $packageResolver);
    }

    protected function renderRoomMode(
        Request $request,
        User $user,
        bool $isGlobalProctor,
        ExamPackageResolver $packageResolver,
    ): View {
        $dateFilter = (string) $request->query('date', 'today');
        $today = now()->toDateString();

        $allSchedules = ExamSchedule::query()
            ->orderBy('exam_date')
            ->orderBy('start_time')
            ->get();

        // Filter jadwal sesuai hak akses pengawas / panitia
        $accessibleSchedules = $isGlobalProctor
            ? $allSchedules
            : $allSchedules->filter(fn (ExamSchedule $s): bool => $s->hasObserver($user->skagamap_user_id));

        if ($dateFilter === 'today') {
            $todaySchedules = $accessibleSchedules->filter(
                fn (ExamSchedule $s): bool => $s->exam_date?->toDateString() === $today
            );
            $schedules = $todaySchedules->isNotEmpty() ? $todaySchedules->values() : $accessibleSchedules->values();
            if ($todaySchedules->isEmpty() && $accessibleSchedules->isNotEmpty()) {
                $dateFilter = 'all';
            }
        } elseif ($dateFilter !== 'all') {
            $schedules = $accessibleSchedules->filter(
                fn (ExamSchedule $s): bool => $s->exam_date?->toDateString() === $dateFilter
            )->values();
        } else {
            $schedules = $accessibleSchedules->values();
        }

        $requestedScheduleId = $request->query('schedule_id');
        $requestedKelasId = $request->query('kelas_id');

        $selectedSchedule = null;
        if ($requestedScheduleId) {
            $selectedSchedule = $accessibleSchedules->firstWhere('skagamap_schedule_id', (int) $requestedScheduleId)
                ?? $accessibleSchedules->firstWhere('id', (int) $requestedScheduleId);
        } elseif ($requestedKelasId) {
            $selectedSchedule = $schedules->firstWhere('skagamap_class_id', (int) $requestedKelasId)
                ?? $accessibleSchedules->firstWhere('skagamap_class_id', (int) $requestedKelasId);
        }

        if (! $selectedSchedule) {
            $selectedSchedule = $schedules->first();
        }

        $rosterRows = collect();
        $resolvedPackage = null;
        $selectedObservers = [];
        $roomStats = [
            'total_students' => 0,
            'not_started' => 0,
            'in_progress' => 0,
            'finished' => 0,
        ];

        if ($selectedSchedule) {
            $resolvedPackage = $packageResolver->resolveForStudentContext([
                'schedule_id' => $selectedSchedule->skagamap_schedule_id,
                'mapel_id' => $selectedSchedule->skagamap_mapel_id,
                'exam_session_id' => $selectedSchedule->skagamap_exam_session_id,
                'cbt_exam_code' => $selectedSchedule->cbt_exam_code,
            ]);

            $students = Student::query()
                ->where('skagamap_kelas_id', $selectedSchedule->skagamap_class_id)
                ->where('status', 'aktif')
                ->orderBy('nama')
                ->get();

            $userIds = $students->pluck('user_id')->filter()->values()->all();

            $attemptsQuery = ExamAttempt::query()
                ->with(['answers', 'package:id,code,title,created_by'])
                ->whereIn('user_id', $userIds)
                ->where(function (Builder $q) use ($selectedSchedule, $resolvedPackage): void {
                    $q->where('skagamap_schedule_id', $selectedSchedule->skagamap_schedule_id);
                    if ($resolvedPackage) {
                        $q->orWhere('exam_package_id', $resolvedPackage->id);
                    }
                })
                ->orderByDesc('id')
                ->get();

            $attemptsByUser = $attemptsQuery->groupBy('user_id')->map(function ($group) {
                return $group->first(fn (ExamAttempt $a): bool => $a->status !== ExamAttempt::STATUS_RESET)
                    ?? $group->first();
            });

            $search = mb_strtolower(trim((string) $request->query('q', '')));

            $rosterRows = $students
                ->map(function (Student $student) use ($attemptsByUser): array {
                    /** @var ExamAttempt|null $attempt */
                    $attempt = $student->user_id ? $attemptsByUser->get($student->user_id) : null;
                    $displayStatus = $attempt?->status ?? 'not_started';

                    $totalQ = $attempt ? count((array) ($attempt->question_order ?? [])) : 0;
                    $answeredQ = $attempt
                        ? $attempt->answers->filter(function ($ans): bool {
                            $p = (array) ($ans->answer ?? []);

                            return ! empty($p['selected']) || trim((string) ($p['text'] ?? '')) !== '';
                        })->count()
                        : 0;

                    return [
                        'student' => $student,
                        'attempt' => $attempt,
                        'display_status' => $displayStatus,
                        'total_questions' => $totalQ,
                        'answered_questions' => $answeredQ,
                    ];
                })
                ->when($search !== '', function ($col) use ($search) {
                    return $col->filter(function (array $row) use ($search): bool {
                        $nama = mb_strtolower((string) $row['student']->nama);
                        $nis = mb_strtolower((string) ($row['student']->nis ?? ''));

                        return str_contains($nama, $search) || str_contains($nis, $search);
                    });
                })
                ->values();

            $roomStats = [
                'total_students' => $students->count(),
                'not_started' => $rosterRows->where('display_status', 'not_started')->count(),
                'in_progress' => $rosterRows->where('display_status', ExamAttempt::STATUS_IN_PROGRESS)->count(),
                'finished' => $rosterRows->whereIn('display_status', [ExamAttempt::STATUS_SUBMITTED, ExamAttempt::STATUS_TIMED_OUT])->count(),
            ];
            $obsIds = array_map('intval', (array) ($selectedSchedule->observer_user_ids ?? []));
            $selectedObservers = $obsIds !== []
                ? User::query()->whereIn('skagamap_user_id', $obsIds)->pluck('name')->all()
                : [];
        }

        return view('admin.monitoring.index', [
            'mode' => 'room',
            'isGlobalProctor' => $isGlobalProctor,
            'schedules' => $schedules,
            'selectedSchedule' => $selectedSchedule,
            'selectedObservers' => $selectedObservers,
            'resolvedPackage' => $resolvedPackage,
            'rosterRows' => $rosterRows,
            'roomStats' => $roomStats,
            'dateFilter' => $dateFilter,
            'filters' => [
                'q' => trim((string) $request->query('q', '')),
                'exam_package_id' => null,
                'status' => null,
                'kelas_id' => null,
                'room_id' => null,
            ],
        ]);
    }

    protected function renderPackagesMode(Request $request, User $user, bool $isGlobalProctor): View
    {
        $packageId = $request->query('exam_package_id');
        $status = $request->query('status');
        $kelasId = $request->query('kelas_id');
        $roomId = $request->query('room_id');
        $search = trim((string) $request->query('q', ''));

        $baseQuery = $this->scopedAttemptsQuery($user)
            ->with(['package:id,code,title,passing_score,created_by', 'student', 'user:id,name', 'answers'])
            ->when($packageId, fn (Builder $q) => $q->where('exam_package_id', (int) $packageId))
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->when($kelasId, fn (Builder $q) => $q->whereHas('student', fn (Builder $s) => $s->where('skagamap_kelas_id', (int) $kelasId)))
            ->when($roomId, fn (Builder $q) => $q->whereHas('student', fn (Builder $s) => $s->where('skagamap_room_id', (int) $roomId)))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->whereHas('student', function (Builder $s) use ($search): void {
                        $s->where('nama', 'like', "%{$search}%")
                            ->orWhere('nis', 'like', "%{$search}%");
                    })->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"));
                });
            });

        $statsQuery = $this->scopedAttemptsQuery($user)
            ->when($packageId, fn (Builder $q) => $q->where('exam_package_id', (int) $packageId));

        $counts = [
            'in_progress' => (clone $statsQuery)->where('status', ExamAttempt::STATUS_IN_PROGRESS)->count(),
            'finished' => (clone $statsQuery)->whereIn('status', [ExamAttempt::STATUS_SUBMITTED, ExamAttempt::STATUS_TIMED_OUT])->count(),
            'reset' => (clone $statsQuery)->where('status', ExamAttempt::STATUS_RESET)->count(),
            'total' => (clone $statsQuery)->count(),
        ];

        $attempts = $baseQuery->latest('updated_at')->paginate(25)->withQueryString();

        $packagesQuery = ExamPackage::query()->orderByDesc('id');
        if (! $isGlobalProctor) {
            $packagesQuery->where('created_by', $user->id);
        }

        return view('admin.monitoring.index', [
            'mode' => 'packages',
            'isGlobalProctor' => $isGlobalProctor,
            'attempts' => $attempts,
            'counts' => $counts,
            'packages' => $packagesQuery->get(['id', 'code', 'title']),
            'kelasList' => Kelas::query()->orderBy('tingkatan')->orderBy('nama')->get(['skagamap_id', 'nama']),
            'rooms' => ExamRoom::query()->orderBy('nama_ruang')->get(['skagamap_id', 'nama_ruang']),
            'filters' => [
                'exam_package_id' => $packageId,
                'status' => $status,
                'kelas_id' => $kelasId,
                'room_id' => $roomId,
                'q' => $search,
            ],
        ]);
    }

    public function resetDevice(Request $request, ExamAttempt $attempt): RedirectResponse
    {
        $this->authorizeProctorAction($request->user(), $attempt);

        if ($attempt->status !== ExamAttempt::STATUS_IN_PROGRESS) {
            return back()->with('error', 'Reset perangkat hanya berlaku untuk sesi yang sedang berlangsung.');
        }

        $attempt->update([
            'device_token' => null,
            'ip_address' => null,
        ]);

        return back()->with('success', 'Kunci perangkat direset. Siswa dapat melanjutkan ujian dari perangkat/browser lain.');
    }

    public function resetScheduleDevices(Request $request, ExamSchedule $schedule): RedirectResponse
    {
        $user = $request->user();
        $isGlobal = $user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian']);

        abort_unless($isGlobal || $schedule->hasObserver($user->skagamap_user_id), 403);

        $studentUserIds = Student::query()
            ->where('skagamap_kelas_id', $schedule->skagamap_class_id)
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->all();

        $affected = ExamAttempt::query()
            ->where('status', ExamAttempt::STATUS_IN_PROGRESS)
            ->whereIn('user_id', $studentUserIds)
            ->update([
                'device_token' => null,
                'ip_address' => null,
            ]);

        return back()->with('success', "Berhasil melepas kunci perangkat untuk {$affected} siswa aktif di kelas {$schedule->class_nama}.");
    }

    public function extendTime(Request $request, ExamAttempt $attempt): RedirectResponse
    {
        $this->authorizeProctorAction($request->user(), $attempt);

        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:120'],
        ]);

        if ($attempt->status !== ExamAttempt::STATUS_IN_PROGRESS) {
            return back()->with('error', 'Tambahan waktu hanya berlaku untuk sesi yang sedang berlangsung.');
        }

        $minutes = (int) $validated['minutes'];
        $baseTime = $attempt->ends_at->isFuture() ? $attempt->ends_at : now();

        $attempt->update([
            'ends_at' => $baseTime->copy()->addMinutes($minutes),
        ]);

        return back()->with('success', "Waktu ujian berhasil ditambah {$minutes} menit.");
    }

    public function forceSubmit(Request $request, ExamAttempt $attempt, ExamScoringService $scoringService): RedirectResponse
    {
        $this->authorizeProctorAction($request->user(), $attempt);

        if ($attempt->isFinished()) {
            return back()->with('error', 'Sesi ujian ini sudah selesai.');
        }

        $scoringService->gradeAndFinalize($attempt, false);

        return back()->with('success', 'Ujian siswa berhasil dikumpulkan paksa dan dinilai.');
    }

    public function resetAttempt(Request $request, ExamAttempt $attempt): RedirectResponse
    {
        $this->authorizeProctorAction($request->user(), $attempt);

        $attempt->update([
            'status' => ExamAttempt::STATUS_RESET,
            'device_token' => null,
        ]);

        return back()->with('success', 'Attempt direset penuh. Siswa dapat memulai ujian ulang dari gerbang ujian.');
    }

    public function gradeForm(Request $request, ExamAttempt $attempt): View
    {
        $this->authorizeGradingAction($request->user(), $attempt);

        $attempt->load(['package', 'student', 'user:id,name']);

        $questionOrder = (array) ($attempt->question_order ?? []);
        $questionIds = array_map(fn (array $item): int => (int) $item['question_id'], $questionOrder);

        $questions = Question::query()
            ->with('options')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');

        $answers = $attempt->answers()->get()->keyBy('question_id');

        $items = [];
        foreach ($questionOrder as $idx => $entry) {
            $question = $questions->get((int) $entry['question_id']);
            if (! $question) {
                continue;
            }

            $items[] = [
                'number' => $idx + 1,
                'question' => $question,
                'answer' => $answers->get($question->id),
            ];
        }

        return view('admin.monitoring.grade', [
            'attempt' => $attempt,
            'items' => $items,
        ]);
    }

    public function saveGrades(Request $request, ExamAttempt $attempt, ExamScoringService $scoringService): RedirectResponse
    {
        $this->authorizeGradingAction($request->user(), $attempt);

        $validated = $request->validate([
            'essay_scores' => ['nullable', 'array'],
            'essay_scores.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $scoresInput = (array) ($validated['essay_scores'] ?? []);
        $questions = Question::query()
            ->whereIn('id', array_map('intval', array_keys($scoresInput)))
            ->where('type', Question::TYPE_ESAI)
            ->get()
            ->keyBy('id');

        DB::transaction(function () use ($attempt, $scoresInput, $questions): void {
            foreach ($scoresInput as $questionId => $rawScore) {
                $question = $questions->get((int) $questionId);
                if (! $question || $rawScore === null || $rawScore === '') {
                    continue;
                }

                $clampedScore = min((float) $question->weight, max(0.0, (float) $rawScore));

                $answerNumber = 1;
                foreach ((array) ($attempt->question_order ?? []) as $idx => $entry) {
                    if ((int) ($entry['question_id'] ?? 0) === $question->id) {
                        $answerNumber = $idx + 1;
                        break;
                    }
                }

                ExamAttemptAnswer::updateOrCreate(
                    [
                        'exam_attempt_id' => $attempt->id,
                        'question_id' => $question->id,
                    ],
                    [
                        'question_number' => $answerNumber,
                        'score' => round($clampedScore, 2),
                        'is_correct' => $clampedScore >= ((float) $question->weight * 0.7),
                    ]
                );
            }
        });

        $scoringService->recalculateTotals($attempt);

        return redirect()
            ->route('admin.monitoring.grade', $attempt)
            ->with('success', 'Skor esai berhasil disimpan dan nilai akhir telah dihitung ulang.');
    }

    public function analysis(Request $request, ExamPackage $examPackage, ExamAnalysisService $analysisService): View
    {
        $this->authorizePackageView($request->user(), $examPackage);

        $examPackage->load(['mapel:skagamap_id,nama_mapel', 'examSession:skagamap_id,nama_ujian']);
        $analysis = $analysisService->analyzePackage($examPackage);

        return view('admin.monitoring.analysis', [
            'package' => $examPackage,
            'analysis' => $analysis,
        ]);
    }

    public function exportExcel(
        Request $request,
        ExamAnalysisService $analysisService,
        XlsxExportService $xlsxService,
    ): BinaryFileResponse {
        $user = $request->user();
        $packageId = $request->query('exam_package_id');
        $kelasId = $request->query('kelas_id');

        $package = null;
        if ($packageId) {
            $package = ExamPackage::findOrFail((int) $packageId);
            $this->authorizePackageView($user, $package);
        }

        $attempts = $this->scopedAttemptsQuery($user)
            ->with(['package:id,code,title,passing_score', 'student', 'user:id,name', 'answers'])
            ->where('status', '!=', ExamAttempt::STATUS_RESET)
            ->when($packageId, fn (Builder $q) => $q->where('exam_package_id', (int) $packageId))
            ->when($kelasId, fn (Builder $q) => $q->whereHas('student', fn (Builder $s) => $s->where('skagamap_kelas_id', (int) $kelasId)))
            ->orderByDesc('final_score')
            ->get();

        $sheets = [
            [
                'name' => 'Rekap Nilai',
                'headers' => [
                    'No',
                    'NIS',
                    'Nama Peserta',
                    'Kelas',
                    'Ruang',
                    'Paket Ujian',
                    'Status',
                    'Terjawab',
                    'Skor Objektif',
                    'Skor Esai',
                    'Skor Maksimal',
                    'Nilai Akhir (0-100)',
                    'Status KKM',
                    'Waktu Mulai',
                    'Waktu Selesai',
                ],
                'rows' => $analysisService->buildScoreExportRows($attempts),
            ],
        ];

        if ($package) {
            $analysis = $analysisService->analyzePackage($package);
            $analysisRows = array_map(fn (array $item): array => [
                $item['number'],
                strtoupper((string) $item['question']->type),
                $item['snippet'],
                (float) $item['question']->weight,
                $item['respondents'],
                $item['correct_count'],
                $item['difficulty'],
                $item['difficulty_label'],
                $item['discrimination'] ?? '-',
                $item['discrimination_label'],
            ], $analysis['items']);

            $sheets[] = [
                'name' => 'Analisis Butir',
                'headers' => [
                    'No Soal',
                    'Tipe',
                    'Cuplikan Soal',
                    'Bobot',
                    'Penjawab (N)',
                    'Benar / Tuntas',
                    'Tingkat Kesukaran (P)',
                    'Kategori Kesukaran',
                    'Daya Beda (D)',
                    'Kategori Daya Beda',
                ],
                'rows' => $analysisRows,
            ];
        }

        $filePath = $xlsxService->generateWorkbook($sheets);
        $filename = $package
            ? 'rekap-nilai-'.strtolower($package->code).'-'.now()->format('Ymd-His').'.xlsx'
            : 'rekap-nilai-cbt-'.now()->format('Ymd-His').'.xlsx';

        return response()
            ->download($filePath, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    protected function scopedAttemptsQuery(User $user): Builder
    {
        $query = ExamAttempt::query();

        if (! $user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian'])) {
            $query->whereHas('package', fn (Builder $q) => $q->where('created_by', $user->id));
        }

        return $query;
    }

    protected function authorizeProctorAction(User $user, ExamAttempt $attempt): void
    {
        if ($user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian'])) {
            return;
        }

        if ((int) $attempt->package?->created_by === (int) $user->id) {
            return;
        }

        $isScheduleObserver = false;
        if ($user->skagamap_user_id) {
            $studentKelasId = $attempt->student?->skagamap_kelas_id;
            $candidateSchedules = ExamSchedule::query()
                ->when($attempt->skagamap_schedule_id, fn (Builder $q) => $q->where('skagamap_schedule_id', $attempt->skagamap_schedule_id))
                ->when(! $attempt->skagamap_schedule_id && $studentKelasId, fn (Builder $q) => $q->where('skagamap_class_id', $studentKelasId))
                ->get();

            $isScheduleObserver = $candidateSchedules->contains(
                fn (ExamSchedule $s): bool => $s->hasObserver($user->skagamap_user_id)
            );
        }

        abort_unless($isScheduleObserver, 403, 'Anda tidak memiliki izin proktor untuk siswa/ruang ini.');
    }

    protected function authorizeGradingAction(User $user, ExamAttempt $attempt): void
    {
        if ($user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian'])) {
            return;
        }

        abort_unless(
            $user->isTeacher() && (int) $attempt->package?->created_by === (int) $user->id,
            403,
            'Anda tidak memiliki izin mengoreksi jawaban esai untuk paket ini.'
        );
    }

    protected function authorizePackageView(User $user, ExamPackage $package): void
    {
        if ($user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian'])) {
            return;
        }

        abort_unless((int) $package->created_by === (int) $user->id, 403);
    }
}
