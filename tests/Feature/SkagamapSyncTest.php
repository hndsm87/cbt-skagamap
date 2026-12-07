<?php

namespace Tests\Feature;

use App\Models\ExamRoom;
use App\Models\ExamSchedule;
use App\Models\ExamSession;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Student;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\SkagamapSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SkagamapSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('cbt.skagamap_base_url', 'http://skagamap.test');
        config()->set('cbt.api_key', 'test-api-key');
    }

    public function test_sync_all_imports_master_data_users_students_and_schedules(): void
    {
        Http::fake([
            'http://skagamap.test/api/cbt/master-data*' => Http::response([
                'ok' => true,
                'data' => [
                    'tahun_ajarans' => [
                        ['id' => 1, 'tahun_akademik' => '2026/2027', 'semester' => 'Ganjil', 'is_aktif' => 1],
                    ],
                    'exam_sessions' => [
                        ['id' => 3, 'nama_ujian' => 'ASAS 2026 Ganjil', 'tahun_ajaran_id' => 1, 'is_aktif' => 1],
                    ],
                    'jurusans' => [
                        ['id' => 2, 'nama_jurusan' => 'Desain Pemodelan dan Informasi Bangunan', 'singkatan' => 'DPIB'],
                    ],
                    'kelas' => [
                        ['id' => 14, 'tingkatan' => 'X', 'nama' => 'X DPIB', 'jurusan_id' => 2],
                    ],
                    'mata_pelajarans' => [
                        ['id' => 12, 'nama_mapel' => 'Matematika', 'kode_mapel' => 'MTK'],
                    ],
                    'exam_rooms' => [
                        ['id' => 1, 'nama_ruang' => 'Ruang 01', 'kapasitas' => 36],
                    ],
                ],
            ], 200),
            'http://skagamap.test/api/cbt/users*' => Http::response([
                'ok' => true,
                'count' => 1,
                'data' => [
                    ['id' => 5, 'name' => 'Guru Matematika', 'nip' => '19850101', 'email' => 'guru@smkn3tgt.sch.id', 'roles' => ['guru']],
                ],
            ], 200),
            'http://skagamap.test/api/cbt/students*' => Http::response([
                'ok' => true,
                'count' => 1,
                'data' => [
                    [
                        'id' => 512,
                        'user_id' => 1025,
                        'nis' => '2024001',
                        'nama' => 'Budi Santoso',
                        'kelas_id' => 14,
                        'kelas_nama' => 'X DPIB',
                        'tingkatan' => 'X',
                        'jurusan_id' => 2,
                        'status' => 'aktif',
                        'room_id' => 1,
                        'room_nama' => 'Ruang 01',
                    ],
                ],
            ], 200),
            'http://skagamap.test/api/cbt/schedules*' => Http::response([
                'ok' => true,
                'count' => 1,
                'data' => [
                    [
                        'id' => 88,
                        'exam_session_id' => 3,
                        'exam_date' => '2026-12-07',
                        'start_time' => '07:30',
                        'end_time' => '09:30',
                        'class_id' => 14,
                        'class_nama' => 'X DPIB',
                        'tingkatan' => 'X',
                        'mapel_id' => 12,
                        'mapel_nama' => 'Matematika',
                        'room_id' => 1,
                        'room_nama' => 'Ruang 01',
                        'link_ujian' => null,
                        'observer_user_ids' => [5],
                    ],
                ],
            ], 200),
        ]);

        $summary = app(SkagamapSyncService::class)->syncAll();

        $this->assertSame(1, $summary['tahun_ajarans']);
        $this->assertSame(1, $summary['students']);
        $this->assertSame(1, $summary['schedules']);

        $this->assertSame(1, TahunAjaran::count());
        $this->assertSame(1, ExamSession::count());
        $this->assertSame(1, Jurusan::count());
        $this->assertSame(1, Kelas::count());
        $this->assertSame(1, MataPelajaran::count());
        $this->assertSame(1, ExamRoom::count());
        $this->assertSame(1, Student::count());
        $this->assertSame(1, ExamSchedule::count());
        $this->assertSame([5], ExamSchedule::first()->observer_user_ids);
        $this->assertSame(2, User::count());
        $this->assertDatabaseHas('sync_logs', ['scope' => 'all', 'status' => 'success']);
    }
}
