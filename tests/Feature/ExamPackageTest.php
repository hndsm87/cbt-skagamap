<?php

namespace Tests\Feature;

use App\Models\ExamPackage;
use App\Models\ExamSchedule;
use App\Models\ExamSession;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\Student;
use App\Models\User;
use App\Services\ExamPackageResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExamPackageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('cbt.skagamap_base_url', 'http://skagamap.test');
        config()->set('cbt.api_key', 'test-api-key');
    }

    public function test_staff_can_create_exam_package_link_schedules_and_resolve_for_student(): void
    {
        Http::fake([
            'http://skagamap.test/api/cbt/sync-schedule-links' => Http::response([
                'ok' => true,
                'updated_count' => 1,
                'cleared_count' => 0,
            ], 200),
        ]);

        $session = ExamSession::create([
            'skagamap_id' => 3,
            'nama_ujian' => 'ASAS 2026 Ganjil',
            'is_aktif' => true,
        ]);

        $mapel = MataPelajaran::create([
            'skagamap_id' => 12,
            'nama_mapel' => 'Matematika',
            'kode_mapel' => 'MTK',
        ]);

        $kelas = Kelas::create([
            'skagamap_id' => 14,
            'tingkatan' => 'X',
            'nama' => 'X DPIB',
        ]);

        $schedule = ExamSchedule::create([
            'skagamap_schedule_id' => 88,
            'skagamap_exam_session_id' => 3,
            'exam_date' => '2026-12-07',
            'start_time' => '07:30',
            'end_time' => '09:30',
            'skagamap_class_id' => 14,
            'class_nama' => 'X DPIB',
            'tingkatan' => 'X',
            'skagamap_mapel_id' => 12,
            'mapel_nama' => 'Matematika',
        ]);

        $guru = User::create([
            'skagamap_user_id' => 50,
            'name' => 'Guru Matematika',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $bank = QuestionBank::create([
            'code' => 'BANK-MTK-1',
            'title' => 'Bank Matematika X',
            'skagamap_mapel_id' => 12,
            'tingkatan' => 'X',
            'is_active' => true,
            'created_by' => $guru->id,
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $bank->questions()->create([
                'order_number' => $i,
                'type' => Question::TYPE_PG,
                'content' => "Soal {$i}",
                'answer_key' => ['A'],
                'weight' => 1,
            ]);
        }

        $this->actingAs($guru)
            ->post(route('admin.exam-packages.store'), [
                'code' => 'mtk-x-01',
                'title' => 'Paket ASAS Matematika X',
                'skagamap_exam_session_id' => $session->skagamap_id,
                'skagamap_mapel_id' => $mapel->skagamap_id,
                'tingkatan' => 'X',
                'duration_minutes' => 90,
                'exam_mode' => ExamPackage::MODE_STRICT,
                'passing_score' => 75,
                'shuffle_questions' => '1',
                'shuffle_options' => '1',
                'is_active' => '1',
                'question_banks' => [$bank->id],
                'bank_counts' => [$bank->id => 3],
                'has_schedule_selector' => '1',
                'schedule_ids' => [$schedule->skagamap_schedule_id],
                'instructions' => 'Kerjakan dengan jujur.',
            ])
            ->assertRedirect();

        $package = ExamPackage::where('code', 'MTK-X-01')->first();
        $this->assertNotNull($package);
        $this->assertSame(3, $package->totalAvailableQuestions());
        $this->assertSame([88], $package->linkedScheduleIds());

        // Resolve by code and mapped schedule_id ONLY (no blind mapel fallback)
        $resolver = app(ExamPackageResolver::class);
        $studentUser = User::create([
            'skagamap_user_id' => 1025,
            'name' => 'Budi Santoso',
            'roles' => ['siswa'],
            'is_active' => true,
        ]);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'skagamap_student_id' => 512,
            'skagamap_user_id' => 1025,
            'nis' => '2024001',
            'nama' => 'Budi Santoso',
            'skagamap_kelas_id' => 14,
            'kelas_nama' => 'X DPIB',
            'tingkatan' => 'X',
        ]);

        $this->assertSame($package->id, $resolver->resolveForStudentContext(['cbt_exam_code' => 'MTK-X-01'], $student)?->id);
        $this->assertSame($package->id, $resolver->resolveForStudentContext(['schedule_id' => 88], $student)?->id);
        $this->assertNull($resolver->resolveForStudentContext(['schedule_id' => 999, 'mapel_id' => 12, 'exam_session_id' => 3], $student));

        // Student entry page displays resolved package
        config()->set('exam.enforce_browser_check', false);
        $this->actingAs($studentUser)
            ->withSession([
                'cbt_active_exam' => [
                    'schedule_id' => 88,
                    'exam_session_id' => 3,
                    'exam_session_nama' => 'ASAS 2026 Ganjil',
                    'mapel_id' => 12,
                    'mapel_nama' => 'Matematika',
                ],
            ])
            ->get(route('exam.entry'))
            ->assertOk()
            ->assertSee('Paket ASAS Matematika X')
            ->assertSee('90 menit')
            ->assertSee('Kerjakan dengan jujur.');
    }

    public function test_exam_package_policy_enforces_role_boundaries(): void
    {
        $guruA = User::create([
            'skagamap_user_id' => 61,
            'name' => 'Guru A',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $guruB = User::create([
            'skagamap_user_id' => 62,
            'name' => 'Guru B',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $panitia = User::create([
            'skagamap_user_id' => 63,
            'name' => 'Panitia',
            'roles' => ['panitia_ujian'],
            'is_active' => true,
        ]);

        $operator = User::create([
            'skagamap_user_id' => 64,
            'name' => 'Operator',
            'roles' => ['operator_ujian'],
            'is_active' => true,
        ]);

        $package = ExamPackage::create([
            'code' => 'PKT-GURU-A',
            'title' => 'Paket Milik Guru A',
            'duration_minutes' => 60,
            'exam_mode' => ExamPackage::MODE_STRICT,
            'created_by' => $guruA->id,
        ]);

        $this->actingAs($guruB)->get(route('admin.exam-packages.show', $package))->assertStatus(403);
        $this->actingAs($operator)->get(route('admin.exam-packages.show', $package))->assertOk();
        $this->actingAs($operator)->get(route('admin.exam-packages.edit', $package))->assertStatus(403);
        $this->actingAs($panitia)->get(route('admin.exam-packages.edit', $package))->assertOk();
    }

    public function test_package_requires_schedule_when_schedules_exist_and_pushes_link_signal_to_skagamap(): void
    {
        Http::fake([
            'http://skagamap.test/api/cbt/sync-schedule-links' => Http::response([
                'ok' => true,
                'updated_count' => 1,
                'cleared_count' => 0,
            ], 200),
        ]);

        $session = ExamSession::create([
            'skagamap_id' => 10,
            'nama_ujian' => 'ASAS 2026',
            'is_aktif' => true,
        ]);

        $mapel = MataPelajaran::create([
            'skagamap_id' => 11,
            'nama_mapel' => 'Informatika',
            'kode_mapel' => 'INF',
        ]);

        $mappedSchedule = ExamSchedule::create([
            'skagamap_schedule_id' => 501,
            'skagamap_exam_session_id' => 10,
            'skagamap_class_id' => 34,
            'class_nama' => 'X APL',
            'tingkatan' => 'X',
            'skagamap_mapel_id' => 11,
            'mapel_nama' => 'Informatika',
        ]);

        $unmappedSchedule = ExamSchedule::create([
            'skagamap_schedule_id' => 502,
            'skagamap_exam_session_id' => 10,
            'skagamap_class_id' => 35,
            'class_nama' => 'X TAB',
            'tingkatan' => 'X',
            'skagamap_mapel_id' => 11,
            'mapel_nama' => 'Informatika',
            'link_ujian' => 'https://forms.gle/guru-lain',
        ]);

        $guru = User::create([
            'skagamap_user_id' => 70,
            'name' => 'Guru Informatika',
            'roles' => ['guru_umum'],
            'is_active' => true,
        ]);

        $bank = QuestionBank::create([
            'code' => 'BANK-INF-X',
            'title' => 'Bank Informatika X',
            'skagamap_mapel_id' => 11,
            'tingkatan' => 'X',
            'is_active' => true,
            'created_by' => $guru->id,
        ]);
        $bank->questions()->create([
            'order_number' => 1,
            'type' => Question::TYPE_PG,
            'content' => 'Soal 1',
            'answer_key' => ['A'],
            'weight' => 1,
        ]);

        $isian = $bank->questions()->create([
            'order_number' => 2,
            'type' => Question::TYPE_ISIAN,
            'content' => 'Soal Isian Audit',
            'answer_key' => ['KUNCI_RAHASIA_ISIAN'],
            'weight' => 2,
        ]);

        // Submitting without schedule_ids when schedules exist fails validation
        $this->actingAs($guru)
            ->post(route('admin.exam-packages.store'), [
                'code' => '',
                'title' => '',
                'skagamap_exam_session_id' => $session->skagamap_id,
                'skagamap_mapel_id' => $mapel->skagamap_id,
                'tingkatan' => 'X',
                'duration_minutes' => 60,
                'exam_mode' => ExamPackage::MODE_STRICT,
                'passing_score' => 75,
                'is_active' => '1',
                'question_banks' => [$bank->id],
                'has_schedule_selector' => '1',
            ])
            ->assertSessionHasErrors('schedule_ids');

        // Submitting with mapped schedule succeeds & notifies SkagaMap
        $this->actingAs($guru)
            ->post(route('admin.exam-packages.store'), [
                'code' => '',
                'title' => '',
                'skagamap_exam_session_id' => $session->skagamap_id,
                'skagamap_mapel_id' => $mapel->skagamap_id,
                'tingkatan' => 'X',
                'duration_minutes' => 60,
                'exam_mode' => ExamPackage::MODE_STRICT,
                'passing_score' => 75,
                'is_active' => '1',
                'question_banks' => [$bank->id],
                'has_schedule_selector' => '1',
                'schedule_ids' => [$mappedSchedule->skagamap_schedule_id],
            ])
            ->assertRedirect();

        $package = ExamPackage::latest('id')->firstOrFail();
        $this->assertStringStartsWith('INF-X-', $package->code);
        $this->assertSame('ASAS 2026 — Informatika — Kelas X', $package->title);

        Http::assertSent(function ($request) use ($package): bool {
            return $request->url() === 'http://skagamap.test/api/cbt/sync-schedule-links'
                && $request['package_code'] === $package->code
                && $request['linked_schedule_ids'] === [501];
        });

        // Mapped schedule resolves, unmapped X TAB schedule does NOT resolve to this package
        $resolver = app(ExamPackageResolver::class);
        $this->assertSame($package->id, $resolver->resolveForStudentContext(['schedule_id' => 501])?->id);
        $this->assertNull($resolver->resolveForStudentContext(['schedule_id' => 502, 'mapel_id' => 11, 'exam_session_id' => 10]));
        $this->assertSame('https://forms.gle/guru-lain', $unmappedSchedule->fresh()->link_ujian);

        // Committee can audit preview & API returns exact question count and ready status
        $panitia = User::create([
            'skagamap_user_id' => 71,
            'name' => 'Panitia Audit',
            'roles' => ['panitia_ujian'],
            'is_active' => true,
        ]);
        $operator = User::create([
            'skagamap_user_id' => 72,
            'name' => 'Operator',
            'roles' => ['operator_ujian'],
            'is_active' => true,
        ]);

        // Panitia sees question & key status, but NOT the actual answer key text
        $this->actingAs($panitia)
            ->get(route('admin.exam-packages.preview', $package))
            ->assertOk()
            ->assertSee('Soal 1')
            ->assertSee('Kunci Terpasang')
            ->assertDontSee('KUNCI_RAHASIA_ISIAN');

        // Owner guru DOES see the actual answer key text
        $this->actingAs($guru)
            ->get(route('admin.exam-packages.preview', $package))
            ->assertOk()
            ->assertSee('KUNCI_RAHASIA_ISIAN');

        $this->actingAs($operator)
            ->get(route('admin.exam-packages.preview', $package))
            ->assertStatus(403);

        $this->withHeaders(['X-CBT-API-KEY' => 'test-api-key'])
            ->getJson('/api/cbt/schedule-packages?schedule_ids=501')
            ->assertOk()
            ->assertJsonPath('data.501.code', $package->code)
            ->assertJsonPath('data.501.questions_count', 2)
            ->assertJsonPath('data.501.ready', true);

        // Empty bank marks ready=false
        $bank->questions()->delete();
        $this->withHeaders(['X-CBT-API-KEY' => 'test-api-key'])
            ->getJson('/api/cbt/schedule-packages?schedule_ids=501')
            ->assertOk()
            ->assertJsonPath('data.501.questions_count', 0)
            ->assertJsonPath('data.501.ready', false);
    }
}
