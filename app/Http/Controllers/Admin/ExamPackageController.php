<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamPackage;
use App\Models\ExamSchedule;
use App\Models\ExamSession;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\QuestionBank;
use App\Models\Student;
use App\Services\SkagamapApiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExamPackageController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ExamPackage::class);

        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $mapelId = $request->query('mapel_id');
        $sessionId = $request->query('session_id');

        $query = ExamPackage::query()
            ->with([
                'mapel:skagamap_id,nama_mapel,kode_mapel',
                'examSession:skagamap_id,nama_ujian',
                'creator:id,name',
                'questionBanks' => fn ($q) => $q->withCount('questions'),
            ]);

        if (! $user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian', 'operator_ujian'])) {
            $query->where('created_by', $user->id);
        }

        $packages = $query
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($mapelId, fn ($q) => $q->where('skagamap_mapel_id', (int) $mapelId))
            ->when($sessionId, fn ($q) => $q->where('skagamap_exam_session_id', (int) $sessionId))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.exam-packages.index', [
            'packages' => $packages,
            'mapels' => MataPelajaran::query()->orderBy('nama_mapel')->get(['skagamap_id', 'nama_mapel']),
            'sessions' => ExamSession::query()->orderByDesc('is_aktif')->orderByDesc('id')->get(['skagamap_id', 'nama_ujian', 'is_aktif']),
            'filters' => [
                'q' => $search,
                'mapel_id' => $mapelId,
                'session_id' => $sessionId,
            ],
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', ExamPackage::class);

        $data = $this->formData($request);
        $activeSession = $data['sessions']->firstWhere('is_aktif', true) ?? $data['sessions']->first();
        $defaultMode = $request->query('mode') === ExamPackage::SCHEDULE_MANDIRI
            ? ExamPackage::SCHEDULE_MANDIRI
            : ExamPackage::SCHEDULE_SKAGAMAP;

        return view('admin.exam-packages.create', [
            ...$data,
            'defaultSessionId' => $activeSession?->skagamap_id,
            'defaultCode' => $this->generateUniqueCode($defaultMode === ExamPackage::SCHEDULE_MANDIRI ? 'UH' : 'CBT'),
            'defaultTitle' => trim(($activeSession?->nama_ujian ? $activeSession->nama_ujian.' - ' : '').'Paket Ujian '.now()->format('d M Y')),
            'defaultScheduleMode' => $defaultMode,
            'defaultAccessToken' => $this->generateAccessToken(),
            'defaultStartsAt' => now()->format('Y-m-d\TH:i'),
            'defaultEndsAt' => now()->addHours(2)->format('Y-m-d\TH:i'),
            'selectedKelasIds' => [],
            'selectedStudentIds' => [],
            'selectedScheduleIds' => [],
        ]);
    }

    public function store(Request $request, SkagamapApiClient $apiClient): RedirectResponse
    {
        Gate::authorize('create', ExamPackage::class);

        $validated = $this->validatePackage($request);
        $userId = $request->user()?->id;
        $scheduleMode = $validated['schedule_mode'];

        [$code, $title] = $this->resolveCodeAndTitle($validated);

        $package = DB::transaction(function () use ($request, $validated, $userId, $code, $title, $scheduleMode): ExamPackage {
            $package = ExamPackage::create([
                'code' => $code,
                'title' => $title,
                'skagamap_exam_session_id' => $scheduleMode === ExamPackage::SCHEDULE_MANDIRI
                    ? null
                    : ($validated['skagamap_exam_session_id'] ?? null),
                'skagamap_mapel_id' => $validated['skagamap_mapel_id'] ?? null,
                'tingkatan' => $validated['tingkatan'] ?? null,
                'duration_minutes' => (int) $validated['duration_minutes'],
                'max_questions' => $validated['max_questions'] ?? null,
                'shuffle_questions' => $request->boolean('shuffle_questions'),
                'shuffle_options' => $request->boolean('shuffle_options'),
                'exam_mode' => $validated['exam_mode'],
                'schedule_mode' => $scheduleMode,
                'require_exam_browser' => $scheduleMode === ExamPackage::SCHEDULE_SKAGAMAP
                    ? true
                    : $request->boolean('require_exam_browser'),
                'starts_at' => $scheduleMode === ExamPackage::SCHEDULE_MANDIRI ? $validated['starts_at'] : null,
                'ends_at' => $scheduleMode === ExamPackage::SCHEDULE_MANDIRI ? $validated['ends_at'] : null,
                'access_token' => $scheduleMode === ExamPackage::SCHEDULE_MANDIRI
                    ? trim((string) $validated['access_token'])
                    : null,
                'passing_score' => (float) $validated['passing_score'],
                'show_score_after_submit' => $request->boolean('show_score_after_submit'),
                'is_active' => $request->boolean('is_active', true),
                'instructions' => $validated['instructions'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            $this->syncRelations($request, $package);

            return $package;
        });

        $syncFeedback = '';
        if (! $package->isMandiri()) {
            $linkedIds = $package->linkedScheduleIds();
            $syncFeedback = $this->pushScheduleLinksToSkagamap($apiClient, $package, $linkedIds, []);
        }

        return redirect()
            ->route('admin.exam-packages.show', $package)
            ->with('success', ($package->isMandiri()
                ? 'Paket & jadwal mandiri guru berhasil dibuat.'
                : 'Paket ujian berhasil dibuat dan jadwal ditautkan.').$syncFeedback);
    }

    public function show(ExamPackage $examPackage): View
    {
        Gate::authorize('view', $examPackage);

        $examPackage->load([
            'mapel:skagamap_id,nama_mapel,kode_mapel',
            'examSession:skagamap_id,nama_ujian',
            'creator:id,name',
            'questionBanks' => fn ($q) => $q->withCount('questions'),
        ]);

        $targetKelasIds = $examPackage->targetKelasIds();
        $targetKelas = $targetKelasIds !== []
            ? Kelas::query()->whereIn('skagamap_id', $targetKelasIds)->orderBy('tingkatan')->orderBy('nama')->get()
            : collect();

        $targetStudents = $examPackage->targetStudents()
            ->orderBy('kelas_nama')
            ->orderBy('nama')
            ->get(['students.id', 'students.nis', 'students.nama', 'students.kelas_nama']);

        $linkedScheduleIds = $examPackage->linkedScheduleIds();
        $linkedSchedules = $linkedScheduleIds !== []
            ? ExamSchedule::query()->whereIn('skagamap_schedule_id', $linkedScheduleIds)->orderBy('exam_date')->orderBy('start_time')->get()
            : collect();

        $candidateSchedules = ExamSchedule::query()
            ->when($examPackage->skagamap_mapel_id, fn ($q) => $q->where('skagamap_mapel_id', $examPackage->skagamap_mapel_id))
            ->when($examPackage->skagamap_exam_session_id, fn ($q) => $q->where('skagamap_exam_session_id', $examPackage->skagamap_exam_session_id))
            ->orderBy('exam_date')
            ->orderBy('start_time')
            ->get();

        return view('admin.exam-packages.show', [
            'package' => $examPackage,
            'targetKelas' => $targetKelas,
            'targetStudents' => $targetStudents,
            'linkedSchedules' => $linkedSchedules,
            'linkedScheduleIds' => $linkedScheduleIds,
            'candidateSchedules' => $candidateSchedules,
        ]);
    }

    public function preview(Request $request, ExamPackage $examPackage): View
    {
        $user = $request->user();
        $canAudit = $user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian'])
            || ($user->isTeacher() && (int) $examPackage->created_by === (int) $user->id);

        abort_unless($canAudit, 403, 'Hanya panitia, admin, atau guru pembuat paket yang dapat melihat pratinjau butir soal.');

        $examPackage->load(['mapel:skagamap_id,nama_mapel', 'examSession:skagamap_id,nama_ujian', 'creator:id,name']);
        $questions = $examPackage->previewQuestions();

        $showAnswerKeys = $user->hasAnyRole(['superadmin', 'admin'])
            || ($user->isTeacher() && (int) $examPackage->created_by === (int) $user->id);

        return view('admin.exam-packages.preview', [
            'package' => $examPackage,
            'questions' => $questions,
            'showAnswerKeys' => $showAnswerKeys,
        ]);
    }

    public function edit(Request $request, ExamPackage $examPackage): View
    {
        Gate::authorize('update', $examPackage);

        $examPackage->load('questionBanks');

        return view('admin.exam-packages.edit', [
            ...$this->formData($request),
            'package' => $examPackage,
            'defaultScheduleMode' => $examPackage->schedule_mode ?? ExamPackage::SCHEDULE_SKAGAMAP,
            'defaultAccessToken' => $examPackage->access_token ?: $this->generateAccessToken(),
            'defaultStartsAt' => $examPackage->starts_at?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i'),
            'defaultEndsAt' => $examPackage->ends_at?->format('Y-m-d\TH:i') ?? now()->addHours(2)->format('Y-m-d\TH:i'),
            'selectedKelasIds' => $examPackage->targetKelasIds(),
            'selectedStudentIds' => $examPackage->targetStudentIds(),
            'selectedScheduleIds' => $examPackage->linkedScheduleIds(),
        ]);
    }

    public function update(Request $request, ExamPackage $examPackage, SkagamapApiClient $apiClient): RedirectResponse
    {
        Gate::authorize('update', $examPackage);

        $validated = $this->validatePackage($request, $examPackage->id);
        $scheduleMode = $validated['schedule_mode'] ?? ExamPackage::SCHEDULE_SKAGAMAP;
        $validated['schedule_mode'] = $scheduleMode;
        [$code, $title] = $this->resolveCodeAndTitle($validated, $examPackage->id);
        $previousScheduleIds = $examPackage->linkedScheduleIds();

        DB::transaction(function () use ($request, $examPackage, $validated, $code, $title, $scheduleMode): void {
            $examPackage->update([
                'code' => $code,
                'title' => $title,
                'skagamap_exam_session_id' => $scheduleMode === ExamPackage::SCHEDULE_MANDIRI
                    ? null
                    : ($validated['skagamap_exam_session_id'] ?? null),
                'skagamap_mapel_id' => $validated['skagamap_mapel_id'] ?? null,
                'tingkatan' => $validated['tingkatan'] ?? null,
                'duration_minutes' => (int) $validated['duration_minutes'],
                'max_questions' => $validated['max_questions'] ?? null,
                'shuffle_questions' => $request->boolean('shuffle_questions'),
                'shuffle_options' => $request->boolean('shuffle_options'),
                'exam_mode' => $validated['exam_mode'],
                'schedule_mode' => $scheduleMode,
                'require_exam_browser' => $scheduleMode === ExamPackage::SCHEDULE_SKAGAMAP
                    ? true
                    : $request->boolean('require_exam_browser'),
                'starts_at' => $scheduleMode === ExamPackage::SCHEDULE_MANDIRI ? $validated['starts_at'] : null,
                'ends_at' => $scheduleMode === ExamPackage::SCHEDULE_MANDIRI ? $validated['ends_at'] : null,
                'access_token' => $scheduleMode === ExamPackage::SCHEDULE_MANDIRI
                    ? trim((string) $validated['access_token'])
                    : null,
                'passing_score' => (float) $validated['passing_score'],
                'show_score_after_submit' => $request->boolean('show_score_after_submit'),
                'is_active' => $request->boolean('is_active'),
                'instructions' => $validated['instructions'] ?? null,
                'updated_by' => $request->user()?->id,
            ]);

            $this->syncRelations($request, $examPackage);
        });

        $examPackage->refresh();
        $currentScheduleIds = $examPackage->linkedScheduleIds();
        $unlinkedIds = array_values(array_diff($previousScheduleIds, $currentScheduleIds));
        $syncFeedback = ($currentScheduleIds !== [] || $unlinkedIds !== [])
            ? $this->pushScheduleLinksToSkagamap($apiClient, $examPackage, $currentScheduleIds, $unlinkedIds)
            : '';

        return redirect()
            ->route('admin.exam-packages.show', $examPackage)
            ->with('success', 'Pengaturan paket ujian berhasil diperbarui.'.$syncFeedback);
    }

    public function syncSchedules(Request $request, ExamPackage $examPackage, SkagamapApiClient $apiClient): RedirectResponse
    {
        Gate::authorize('update', $examPackage);

        $validated = $request->validate([
            'schedule_ids' => ['required', 'array', 'min:1'],
            'schedule_ids.*' => ['integer'],
        ], [
            'schedule_ids.required' => 'Pilih minimal satu jadwal ujian untuk paket ini.',
        ]);

        $previousScheduleIds = $examPackage->linkedScheduleIds();
        $scheduleIds = array_values(array_unique(array_map('intval', $validated['schedule_ids'])));

        $this->persistScheduleMapping($examPackage, $scheduleIds);

        $unlinkedIds = array_values(array_diff($previousScheduleIds, $scheduleIds));
        $syncFeedback = $this->pushScheduleLinksToSkagamap($apiClient, $examPackage, $scheduleIds, $unlinkedIds);

        return back()->with('success', 'Pemetaan jadwal SkagaMap ke paket ujian berhasil disimpan.'.$syncFeedback);
    }

    public function destroy(ExamPackage $examPackage, SkagamapApiClient $apiClient): RedirectResponse
    {
        Gate::authorize('delete', $examPackage);

        $linkedIds = $examPackage->linkedScheduleIds();
        $code = $examPackage->code;
        $title = $examPackage->title;

        $examPackage->delete();

        if ($linkedIds !== []) {
            $apiClient->syncScheduleLinks($code, $title, [], $linkedIds);
            ExamSchedule::query()
                ->whereIn('skagamap_schedule_id', $linkedIds)
                ->where('link_ujian', 'like', '%/student/exam/cbt/%')
                ->update(['link_ujian' => null]);
        }

        return redirect()
            ->route('admin.exam-packages.index')
            ->with('success', 'Paket ujian berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function formData(Request $request): array
    {
        $user = $request->user();

        $banksQuery = QuestionBank::query()
            ->with('mapel:skagamap_id,nama_mapel')
            ->withCount('questions')
            ->where('is_active', true);

        if (! $user->hasAnyRole(['superadmin', 'admin', 'panitia_ujian'])) {
            $banksQuery->where(function ($q) use ($user): void {
                $q->where('created_by', $user->id)->orWhere('is_shared', true);
            });
        }

        $mappedScheduleMap = DB::table('exam_package_schedules')
            ->join('exam_packages', 'exam_packages.id', '=', 'exam_package_schedules.exam_package_id')
            ->pluck('exam_packages.code', 'exam_package_schedules.skagamap_schedule_id')
            ->all();

        return [
            'sessions' => ExamSession::query()->orderByDesc('is_aktif')->orderByDesc('id')->get(['skagamap_id', 'nama_ujian', 'is_aktif']),
            'mapels' => MataPelajaran::query()->orderBy('nama_mapel')->get(['skagamap_id', 'nama_mapel', 'kode_mapel']),
            'kelasList' => Kelas::query()->orderBy('tingkatan')->orderBy('nama')->get(['skagamap_id', 'tingkatan', 'nama']),
            'studentsList' => Student::query()
                ->where('status', 'aktif')
                ->orderBy('kelas_nama')
                ->orderBy('nama')
                ->get(['id', 'skagamap_kelas_id', 'kelas_nama', 'nis', 'nama']),
            'questionBanks' => $banksQuery->orderBy('title')->get(),
            'schedules' => ExamSchedule::query()->orderBy('exam_date')->orderBy('start_time')->get(),
            'mappedScheduleMap' => $mappedScheduleMap,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatePackage(Request $request, ?int $ignoreId = null): array
    {
        $scheduleMode = $request->input('schedule_mode', ExamPackage::SCHEDULE_SKAGAMAP);
        $isMandiri = $scheduleMode === ExamPackage::SCHEDULE_MANDIRI;
        $hasSchedulesInDb = ExamSchedule::query()->exists();
        $scheduleRules = (! $isMandiri && $hasSchedulesInDb && $request->boolean('has_schedule_selector'))
            ? ['required', 'array', 'min:1']
            : ['nullable', 'array'];

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:60', 'alpha_dash', Rule::unique('exam_packages', 'code')->ignore($ignoreId)],
            'title' => ['nullable', 'string', 'max:255'],
            'schedule_mode' => ['nullable', Rule::in([
                ExamPackage::SCHEDULE_SKAGAMAP,
                ExamPackage::SCHEDULE_MANDIRI,
            ])],
            'skagamap_exam_session_id' => ['nullable', 'integer'],
            'skagamap_mapel_id' => ['nullable', 'integer'],
            'tingkatan' => ['nullable', 'string', 'max:20'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'max_questions' => ['nullable', 'integer', 'min:1', 'max:500'],
            'exam_mode' => ['required', Rule::in([
                ExamPackage::MODE_STRICT,
                ExamPackage::MODE_TERJADWAL,
                ExamPackage::MODE_LATIHAN,
            ])],
            'require_exam_browser' => ['nullable', 'boolean'],
            'starts_at' => [$isMandiri ? 'required' : 'nullable', 'date'],
            'ends_at' => [$isMandiri ? 'required' : 'nullable', 'date', 'after:starts_at'],
            'access_token' => [$isMandiri ? 'required' : 'nullable', 'string', 'min:3', 'max:32'],
            'passing_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'question_banks' => ['required', 'array', 'min:1'],
            'question_banks.*' => ['integer', 'exists:question_banks,id'],
            'bank_counts' => ['nullable', 'array'],
            'kelas_ids' => [
                Rule::requiredIf(fn (): bool => $isMandiri && empty($request->input('student_ids'))),
                'array',
            ],
            'kelas_ids.*' => ['integer'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'schedule_ids' => $scheduleRules,
            'schedule_ids.*' => ['integer'],
        ], [
            'question_banks.required' => 'Pilih minimal satu Bank Soal untuk paket ujian ini.',
            'schedule_ids.required' => 'Pilih minimal satu jadwal ujian agar paket tidak salah sasaran ke kelas lain.',
            'starts_at.required' => 'Waktu mulai jadwal mandiri wajib diisi.',
            'ends_at.required' => 'Waktu selesai jadwal mandiri wajib diisi.',
            'ends_at.after' => 'Waktu selesai harus lebih lambat daripada waktu mulai.',
            'access_token.required' => 'Token / password mandiri wajib diisi untuk menjaga akses siswa.',
            'access_token.min' => 'Token / password mandiri minimal 3 karakter.',
            'kelas_ids.required' => 'Pilih minimal satu Kelas atau Siswa peserta untuk jadwal mandiri.',
        ]);

        $validated['schedule_mode'] = $validated['schedule_mode'] ?? ExamPackage::SCHEDULE_SKAGAMAP;

        return $validated;
    }

    protected function syncRelations(Request $request, ExamPackage $package): void
    {
        $selectedBanks = array_values(array_unique(array_map('intval', (array) $request->input('question_banks', []))));
        $bankCounts = (array) $request->input('bank_counts', []);

        $syncPayload = [];
        $order = 1;
        foreach ($selectedBanks as $bankId) {
            $rawCount = $bankCounts[$bankId] ?? null;
            $count = ($rawCount !== null && $rawCount !== '' && (int) $rawCount > 0) ? (int) $rawCount : null;
            $syncPayload[$bankId] = [
                'question_count' => $count,
                'sort_order' => $order++,
            ];
        }
        $package->questionBanks()->sync($syncPayload);

        if ($package->isMandiri()) {
            $kelasIds = array_values(array_unique(array_map('intval', (array) $request->input('kelas_ids', []))));
            DB::table('exam_package_kelas')->where('exam_package_id', $package->id)->delete();
            if ($kelasIds !== []) {
                $now = now();
                $rows = array_map(fn (int $kelasId): array => [
                    'exam_package_id' => $package->id,
                    'skagamap_kelas_id' => $kelasId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $kelasIds);
                DB::table('exam_package_kelas')->insert($rows);
            }

            $studentIds = array_values(array_unique(array_map('intval', (array) $request->input('student_ids', []))));
            $package->targetStudents()->sync($studentIds);
            $this->persistScheduleMapping($package, []);

            return;
        }

        if ($request->has('kelas_ids')) {
            $kelasIds = array_values(array_unique(array_map('intval', (array) $request->input('kelas_ids', []))));
            DB::table('exam_package_kelas')->where('exam_package_id', $package->id)->delete();
            if ($kelasIds !== []) {
                $now = now();
                $rows = array_map(fn (int $kelasId): array => [
                    'exam_package_id' => $package->id,
                    'skagamap_kelas_id' => $kelasId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $kelasIds);
                DB::table('exam_package_kelas')->insert($rows);
            }
        }

        $package->targetStudents()->sync([]);

        if ($request->boolean('has_schedule_selector') || $request->has('schedule_ids')) {
            $scheduleIds = array_values(array_unique(array_map('intval', (array) $request->input('schedule_ids', []))));
            $this->persistScheduleMapping($package, $scheduleIds);
        }
    }

    /**
     * @param  array<int, int>  $scheduleIds
     */
    protected function persistScheduleMapping(ExamPackage $package, array $scheduleIds): void
    {
        DB::table('exam_package_schedules')
            ->where('exam_package_id', $package->id)
            ->delete();

        if ($scheduleIds !== []) {
            DB::table('exam_package_schedules')
                ->whereIn('skagamap_schedule_id', $scheduleIds)
                ->delete();

            $now = now();
            $rows = array_map(fn (int $schedId): array => [
                'exam_package_id' => $package->id,
                'skagamap_schedule_id' => $schedId,
                'created_at' => $now,
                'updated_at' => $now,
            ], $scheduleIds);

            DB::table('exam_package_schedules')->insert($rows);
        }
    }

    /**
     * @param  array<int, int>  $linkedIds
     * @param  array<int, int>  $unlinkedIds
     */
    protected function pushScheduleLinksToSkagamap(
        SkagamapApiClient $apiClient,
        ExamPackage $package,
        array $linkedIds,
        array $unlinkedIds,
    ): string {
        $skagamapBase = rtrim((string) config('cbt.skagamap_base_url'), '/');

        foreach ($linkedIds as $schedId) {
            ExamSchedule::query()
                ->where('skagamap_schedule_id', $schedId)
                ->update([
                    'cbt_exam_code' => $package->code,
                    'link_ujian' => "{$skagamapBase}/student/exam/cbt/{$schedId}?code=".urlencode($package->code),
                ]);
        }

        if ($unlinkedIds !== []) {
            ExamSchedule::query()
                ->whereIn('skagamap_schedule_id', $unlinkedIds)
                ->where('link_ujian', 'like', '%/student/exam/cbt/%')
                ->update(['cbt_exam_code' => null, 'link_ujian' => null]);
        }

        $result = $apiClient->syncScheduleLinks($package->code, $package->title, $linkedIds, $unlinkedIds);
        if ($result['ok']) {
            if ($result['updated_count'] > 0 || $result['cleared_count'] > 0) {
                return " Status link di SkagaMap ikut diperbarui ({$result['updated_count']} terisi).";
            }

            return '';
        }

        return ' (Catatan: pembaruan link ke SkagaMap gagal — '.($result['message'] ?? 'koneksi gagal').')';
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{0: string, 1: string}
     */
    protected function resolveCodeAndTitle(array $validated, ?int $ignoreId = null): array
    {
        $mapel = ! empty($validated['skagamap_mapel_id'])
            ? MataPelajaran::query()->where('skagamap_id', (int) $validated['skagamap_mapel_id'])->first()
            : null;
        $isMandiri = ($validated['schedule_mode'] ?? ExamPackage::SCHEDULE_SKAGAMAP) === ExamPackage::SCHEDULE_MANDIRI;
        $session = (! $isMandiri && ! empty($validated['skagamap_exam_session_id']))
            ? ExamSession::query()->where('skagamap_id', (int) $validated['skagamap_exam_session_id'])->first()
            : null;

        $tingkatan = trim((string) ($validated['tingkatan'] ?? ''));

        $rawCode = strtoupper(trim((string) ($validated['code'] ?? '')));
        if ($rawCode === '') {
            $fallbackPrefix = $isMandiri ? 'UH' : 'CBT';
            $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($mapel?->kode_mapel ?: $fallbackPrefix)));
            $prefix = $prefix !== '' ? substr($prefix, 0, 8) : $fallbackPrefix;
            if ($tingkatan !== '') {
                $prefix .= '-'.$tingkatan;
            }
            $rawCode = $this->generateUniqueCode($prefix, $ignoreId);
        }

        $rawTitle = trim((string) ($validated['title'] ?? ''));
        if ($rawTitle === '') {
            $parts = [];
            if ($isMandiri) {
                $parts[] = 'Ujian Mandiri';
            } elseif ($session) {
                $parts[] = $session->nama_ujian;
            }
            $parts[] = $mapel ? $mapel->nama_mapel : 'Paket Ujian CBT';
            if ($tingkatan !== '') {
                $parts[] = 'Kelas '.$tingkatan;
            }
            $rawTitle = implode(' — ', $parts);
        }

        return [$rawCode, $rawTitle];
    }

    protected function generateUniqueCode(string $prefix, ?int $ignoreId = null): string
    {
        $cleanPrefix = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9-]/', '', $prefix), '-')) ?: 'CBT';
        $counter = 1;

        do {
            $candidate = sprintf('%s-%02d', $cleanPrefix, $counter++);
            $exists = ExamPackage::query()
                ->where('code', $candidate)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();
        } while ($exists);

        return $candidate;
    }

    protected function generateAccessToken(int $length = 6): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $token = '';

        for ($i = 0; $i < $length; $i++) {
            $token .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $token;
    }
}
