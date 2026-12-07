<?php

namespace App\Services;

use App\Models\ExamRoom;
use App\Models\ExamSchedule;
use App\Models\ExamSession;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Student;
use App\Models\SyncLog;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class SkagamapSyncService
{
    public function __construct(
        protected SkagamapApiClient $apiClient,
    ) {}

    /**
     * @return array<string, int>
     */
    public function syncAll(?int $triggeredByUserId = null): array
    {
        return $this->runWithLog('all', $triggeredByUserId, function (): array {
            $masterSummary = $this->syncMasterDataWithoutLog();
            $usersCount = $this->syncUsersWithoutLog();
            $studentsCount = $this->syncStudentsWithoutLog('active');
            $schedulesCount = $this->syncSchedulesWithoutLog('active');

            return [
                ...$masterSummary,
                'users' => $usersCount,
                'students' => $studentsCount,
                'schedules' => $schedulesCount,
            ];
        });
    }

    /**
     * @return array<string, int>
     */
    public function syncScope(string $scope, ?int $triggeredByUserId = null): array
    {
        return match ($scope) {
            'master' => $this->runWithLog('master', $triggeredByUserId, fn (): array => $this->syncMasterDataWithoutLog()),
            'users' => $this->runWithLog('users', $triggeredByUserId, fn (): array => ['users' => $this->syncUsersWithoutLog()]),
            'students' => $this->runWithLog('students', $triggeredByUserId, fn (): array => ['students' => $this->syncStudentsWithoutLog('active')]),
            'schedules' => $this->runWithLog('schedules', $triggeredByUserId, fn (): array => ['schedules' => $this->syncSchedulesWithoutLog('active')]),
            default => $this->syncAll($triggeredByUserId),
        };
    }

    /**
     * @return array<string, int>
     */
    protected function syncMasterDataWithoutLog(): array
    {
        $response = $this->apiClient->masterData();
        $data = $response['data'] ?? [];
        $now = now();

        return DB::transaction(function () use ($data, $now): array {
            $tahunAjarans = collect($data['tahun_ajarans'] ?? [])->map(fn (array $row): array => [
                'skagamap_id' => (int) $row['id'],
                'tahun_akademik' => (string) $row['tahun_akademik'],
                'semester' => $row['semester'] ?? null,
                'is_aktif' => (bool) ($row['is_aktif'] ?? false),
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($tahunAjarans !== []) {
                TahunAjaran::upsert($tahunAjarans, ['skagamap_id'], ['tahun_akademik', 'semester', 'is_aktif', 'updated_at']);
            }

            $sessions = collect($data['exam_sessions'] ?? [])->map(fn (array $row): array => [
                'skagamap_id' => (int) $row['id'],
                'nama_ujian' => (string) $row['nama_ujian'],
                'skagamap_tahun_ajaran_id' => isset($row['tahun_ajaran_id']) ? (int) $row['tahun_ajaran_id'] : null,
                'is_aktif' => (bool) ($row['is_aktif'] ?? false),
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($sessions !== []) {
                ExamSession::upsert($sessions, ['skagamap_id'], ['nama_ujian', 'skagamap_tahun_ajaran_id', 'is_aktif', 'updated_at']);
            }

            $jurusans = collect($data['jurusans'] ?? [])->map(fn (array $row): array => [
                'skagamap_id' => (int) $row['id'],
                'nama_jurusan' => (string) $row['nama_jurusan'],
                'singkatan' => $row['singkatan'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($jurusans !== []) {
                Jurusan::upsert($jurusans, ['skagamap_id'], ['nama_jurusan', 'singkatan', 'updated_at']);
            }

            $kelas = collect($data['kelas'] ?? [])->map(fn (array $row): array => [
                'skagamap_id' => (int) $row['id'],
                'tingkatan' => (string) ($row['tingkatan'] ?? ''),
                'nama' => (string) $row['nama'],
                'skagamap_jurusan_id' => isset($row['jurusan_id']) ? (int) $row['jurusan_id'] : null,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($kelas !== []) {
                Kelas::upsert($kelas, ['skagamap_id'], ['tingkatan', 'nama', 'skagamap_jurusan_id', 'updated_at']);
            }

            $mapels = collect($data['mata_pelajarans'] ?? [])->map(fn (array $row): array => [
                'skagamap_id' => (int) $row['id'],
                'nama_mapel' => (string) $row['nama_mapel'],
                'kode_mapel' => $row['kode_mapel'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($mapels !== []) {
                MataPelajaran::upsert($mapels, ['skagamap_id'], ['nama_mapel', 'kode_mapel', 'updated_at']);
            }

            $rooms = collect($data['exam_rooms'] ?? [])->map(fn (array $row): array => [
                'skagamap_id' => (int) $row['id'],
                'nama_ruang' => (string) $row['nama_ruang'],
                'kapasitas' => isset($row['kapasitas']) ? (int) $row['kapasitas'] : null,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($rooms !== []) {
                ExamRoom::upsert($rooms, ['skagamap_id'], ['nama_ruang', 'kapasitas', 'updated_at']);
            }

            return [
                'tahun_ajarans' => count($tahunAjarans),
                'exam_sessions' => count($sessions),
                'jurusans' => count($jurusans),
                'kelas' => count($kelas),
                'mata_pelajarans' => count($mapels),
                'exam_rooms' => count($rooms),
            ];
        });
    }

    protected function syncUsersWithoutLog(): int
    {
        $response = $this->apiClient->users();
        $rows = $response['data'] ?? [];

        return DB::transaction(function () use ($rows): int {
            $count = 0;

            foreach ($rows as $row) {
                $skagamapUserId = (int) $row['id'];
                $email = isset($row['email']) && $row['email'] !== '' ? (string) $row['email'] : null;

                $user = User::query()
                    ->where('skagamap_user_id', $skagamapUserId)
                    ->when($email !== null, fn ($q) => $q->orWhere('email', $email))
                    ->first();

                $attributes = [
                    'skagamap_user_id' => $skagamapUserId,
                    'name' => (string) $row['name'],
                    'nip' => $row['nip'] ?? null,
                    'email' => $email,
                    'roles' => array_values($row['roles'] ?? []),
                    'is_active' => true,
                ];

                if ($user) {
                    $user->update($attributes);
                } else {
                    User::create($attributes);
                }

                $count++;
            }

            return $count;
        });
    }

    protected function syncStudentsWithoutLog(int|string|null $examSessionId = 'active'): int
    {
        $response = $this->apiClient->students(examSessionId: $examSessionId);
        $rows = $response['data'] ?? [];

        return DB::transaction(function () use ($rows): int {
            $count = 0;

            foreach ($rows as $row) {
                $skagamapStudentId = (int) $row['id'];
                $skagamapUserId = isset($row['user_id']) ? (int) $row['user_id'] : null;
                $userId = null;

                if ($skagamapUserId !== null) {
                    $user = User::query()->where('skagamap_user_id', $skagamapUserId)->first();
                    if ($user) {
                        if (! $user->isStaff() && ! $user->hasRole('siswa')) {
                            $user->update(['roles' => array_values(array_unique([...($user->roles ?? []), 'siswa']))]);
                        }
                    } else {
                        $user = User::create([
                            'skagamap_user_id' => $skagamapUserId,
                            'name' => (string) $row['nama'],
                            'roles' => ['siswa'],
                            'is_active' => ($row['status'] ?? 'aktif') === 'aktif',
                        ]);
                    }
                    $userId = $user->id;
                }

                Student::updateOrCreate(
                    ['skagamap_student_id' => $skagamapStudentId],
                    [
                        'user_id' => $userId,
                        'skagamap_user_id' => $skagamapUserId,
                        'nis' => $row['nis'] ?? null,
                        'nama' => (string) $row['nama'],
                        'skagamap_kelas_id' => isset($row['kelas_id']) ? (int) $row['kelas_id'] : null,
                        'kelas_nama' => $row['kelas_nama'] ?? null,
                        'tingkatan' => $row['tingkatan'] ?? null,
                        'skagamap_jurusan_id' => isset($row['jurusan_id']) ? (int) $row['jurusan_id'] : null,
                        'skagamap_room_id' => isset($row['room_id']) ? (int) $row['room_id'] : null,
                        'room_nama' => $row['room_nama'] ?? null,
                        'status' => (string) ($row['status'] ?? 'aktif'),
                    ]
                );

                $count++;
            }

            return $count;
        });
    }

    protected function syncSchedulesWithoutLog(int|string|null $examSessionId = 'active'): int
    {
        $response = $this->apiClient->schedules(examSessionId: $examSessionId);
        $rows = $response['data'] ?? [];
        $now = now();

        return DB::transaction(function () use ($rows, $now): int {
            $payload = collect($rows)->map(fn (array $row): array => [
                'skagamap_schedule_id' => (int) $row['id'],
                'skagamap_exam_session_id' => isset($row['exam_session_id']) ? (int) $row['exam_session_id'] : null,
                'exam_date' => $row['exam_date'] ?? null,
                'start_time' => $row['start_time'] ?? null,
                'end_time' => $row['end_time'] ?? null,
                'skagamap_class_id' => isset($row['class_id']) ? (int) $row['class_id'] : null,
                'class_nama' => $row['class_nama'] ?? null,
                'tingkatan' => $row['tingkatan'] ?? null,
                'skagamap_mapel_id' => isset($row['mapel_id']) ? (int) $row['mapel_id'] : null,
                'mapel_nama' => $row['mapel_nama'] ?? null,
                'skagamap_room_id' => isset($row['room_id']) ? (int) $row['room_id'] : null,
                'room_nama' => $row['room_nama'] ?? null,
                'link_ujian' => $row['link_ujian'] ?? null,
                'observer_user_ids' => json_encode(array_values(array_map('intval', (array) ($row['observer_user_ids'] ?? [])))),
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            if ($payload !== []) {
                ExamSchedule::upsert(
                    $payload,
                    ['skagamap_schedule_id'],
                    [
                        'skagamap_exam_session_id',
                        'exam_date',
                        'start_time',
                        'end_time',
                        'skagamap_class_id',
                        'class_nama',
                        'tingkatan',
                        'skagamap_mapel_id',
                        'mapel_nama',
                        'skagamap_room_id',
                        'room_nama',
                        'link_ujian',
                        'observer_user_ids',
                        'updated_at',
                    ]
                );
            }

            return count($payload);
        });
    }

    /**
     * @param  callable(): array<string, int>  $callback
     * @return array<string, int>
     */
    protected function runWithLog(string $scope, ?int $triggeredByUserId, callable $callback): array
    {
        try {
            $summary = $callback();

            SyncLog::create([
                'scope' => $scope,
                'status' => 'success',
                'summary' => $summary,
                'triggered_by' => $triggeredByUserId,
                'synced_at' => now(),
            ]);

            return $summary;
        } catch (Throwable $exception) {
            SyncLog::create([
                'scope' => $scope,
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'triggered_by' => $triggeredByUserId,
                'synced_at' => now(),
            ]);

            throw $exception;
        }
    }
}
