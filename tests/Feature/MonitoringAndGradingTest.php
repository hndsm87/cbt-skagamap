<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptAnswer;
use App\Models\ExamPackage;
use App\Models\ExamSchedule;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class MonitoringAndGradingTest extends TestCase
{
    use RefreshDatabase;

    public function test_proctor_can_reset_device_extend_time_force_submit_and_reset_attempt(): void
    {
        $operator = User::create([
            'skagamap_user_id' => 501,
            'name' => 'Operator Proktor',
            'roles' => ['operator_ujian'],
            'is_active' => true,
        ]);

        [$package, $pg, $esai] = $this->createPackageWithPgAndEssay();
        $attempt = $this->createAttempt($package, 3001, 'Siswa Uji', '2024100', [$pg, $esai], ExamAttempt::STATUS_IN_PROGRESS);
        $attempt->update(['device_token' => 'locked-token-xyz']);

        $this->actingAs($operator)
            ->get(route('admin.monitoring.index'))
            ->assertOk()
            ->assertSee('Siswa Uji');

        // Reset device
        $this->actingAs($operator)
            ->post(route('admin.monitoring.attempts.reset-device', $attempt))
            ->assertRedirect();
        $this->assertNull($attempt->fresh()->device_token);

        // Extend time +15 minutes
        $originalEnds = $attempt->ends_at->copy();
        $this->actingAs($operator)
            ->post(route('admin.monitoring.attempts.extend-time', $attempt), ['minutes' => 15])
            ->assertRedirect();
        $this->assertTrue($attempt->fresh()->ends_at->greaterThan($originalEnds));

        // Force submit
        ExamAttemptAnswer::create([
            'exam_attempt_id' => $attempt->id,
            'question_id' => $pg->id,
            'question_number' => 1,
            'answer' => ['selected' => 'A'],
        ]);

        $this->actingAs($operator)
            ->post(route('admin.monitoring.attempts.force-submit', $attempt))
            ->assertRedirect();

        $attempt->refresh();
        $this->assertSame(ExamAttempt::STATUS_SUBMITTED, $attempt->status);
        $this->assertEquals(2.00, (float) $attempt->objective_score);

        // Reset full attempt
        $this->actingAs($operator)
            ->post(route('admin.monitoring.attempts.reset-attempt', $attempt))
            ->assertRedirect();
        $this->assertSame(ExamAttempt::STATUS_RESET, $attempt->fresh()->status);
    }

    public function test_teacher_can_grade_essay_and_operator_cannot(): void
    {
        $guru = User::create([
            'skagamap_user_id' => 502,
            'name' => 'Guru Penilai',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $operator = User::create([
            'skagamap_user_id' => 503,
            'name' => 'Operator',
            'roles' => ['operator_ujian'],
            'is_active' => true,
        ]);

        [$package, $pg, $esai] = $this->createPackageWithPgAndEssay($guru->id);
        $attempt = $this->createAttempt($package, 3002, 'Andi Wijaya', '2024101', [$pg, $esai], ExamAttempt::STATUS_SUBMITTED);

        // PG correct (weight 2)
        ExamAttemptAnswer::create([
            'exam_attempt_id' => $attempt->id,
            'question_id' => $pg->id,
            'question_number' => 1,
            'answer' => ['selected' => 'A'],
            'is_correct' => true,
            'score' => 2.00,
        ]);

        // Essay answer (max weight 8)
        ExamAttemptAnswer::create([
            'exam_attempt_id' => $attempt->id,
            'question_id' => $esai->id,
            'question_number' => 2,
            'answer' => ['text' => 'Jawaban uraian lengkap.'],
        ]);

        $attempt->update([
            'objective_score' => 2.00,
            'max_score' => 10.00,
            'final_score' => 20.00,
        ]);

        // Operator blocked from essay grading
        $this->actingAs($operator)
            ->get(route('admin.monitoring.grade', $attempt))
            ->assertStatus(403);

        // Guru saves essay score 6.00 => total (2 + 6) / 10 = 80.00
        $this->actingAs($guru)
            ->post(route('admin.monitoring.grade.save', $attempt), [
                'essay_scores' => [
                    $esai->id => 6.00,
                ],
            ])
            ->assertRedirect(route('admin.monitoring.grade', $attempt));

        $attempt->refresh();
        $this->assertEquals(6.00, (float) $attempt->essay_score);
        $this->assertEquals(80.00, (float) $attempt->final_score);
    }

    public function test_item_analysis_and_xlsx_export_work_correctly(): void
    {
        $admin = User::create([
            'skagamap_user_id' => 504,
            'name' => 'Admin CBT',
            'roles' => ['admin'],
            'is_active' => true,
        ]);

        [$package, $pg, $esai] = $this->createPackageWithPgAndEssay();

        // Create 4 finished attempts for discrimination index calculation
        foreach ([1 => ['A', 100], 2 => ['A', 80], 3 => ['B', 40], 4 => ['C', 20]] as $idx => [$picked, $finalScore]) {
            $att = $this->createAttempt($package, 3100 + $idx, "Siswa {$idx}", "202420{$idx}", [$pg, $esai], ExamAttempt::STATUS_SUBMITTED);
            $att->update(['final_score' => $finalScore, 'objective_score' => $picked === 'A' ? 2 : 0, 'max_score' => 10]);

            ExamAttemptAnswer::create([
                'exam_attempt_id' => $att->id,
                'question_id' => $pg->id,
                'question_number' => 1,
                'answer' => ['selected' => $picked],
                'is_correct' => $picked === 'A',
                'score' => $picked === 'A' ? 2.0 : 0.0,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.exam-packages.analysis', $package))
            ->assertOk()
            ->assertSee('0.50') // P = 2/4 = 0.50
            ->assertSee('Sedang');

        // Export Excel (.xlsx)
        $exportRes = $this->actingAs($admin)
            ->get(route('admin.monitoring.export-excel', ['exam_package_id' => $package->id]));

        $exportRes->assertOk();
        $binaryFile = $exportRes->getFile();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($binaryFile->getPathname()) === true);
        $sheet1 = $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2 = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();

        $this->assertNotFalse($sheet1);
        $this->assertNotFalse($sheet2);
        $this->assertStringContainsString('Siswa 1', $sheet1);
        $this->assertStringContainsString('Analisis Butir', $zip->open($binaryFile->getPathname()) ? ($zip->getFromName('xl/workbook.xml') ?: '') : '');
        $zip->close();
    }

    public function test_room_observer_sees_full_class_roster_and_can_reset_device_without_grading_access(): void
    {
        config()->set('cbt.api_key', 'test-webhook-key');

        $creatorGuru = User::create([
            'skagamap_user_id' => 601,
            'name' => 'Pembuat Soal',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $observerGuru = User::create([
            'skagamap_user_id' => 602,
            'name' => 'Pengawas Ruang 01',
            'roles' => ['guru_umum'],
            'is_active' => true,
        ]);

        [$package, $pg, $esai] = $this->createPackageWithPgAndEssay($creatorGuru->id);

        $schedule = ExamSchedule::create([
            'skagamap_schedule_id' => 777,
            'skagamap_exam_session_id' => 3,
            'exam_date' => now()->toDateString(),
            'start_time' => '07:30',
            'end_time' => '09:30',
            'skagamap_class_id' => 14,
            'class_nama' => 'X DPIB',
            'skagamap_mapel_id' => 12,
            'mapel_nama' => 'Matematika',
            'skagamap_room_id' => 1,
            'room_nama' => 'Ruang 01',
            'observer_user_ids' => [602],
        ]);

        // Siswa 1 sudah mulai ujian (terkunci device)
        $attempt = $this->createAttempt($package, 3201, 'Siswa Hadir', '2024301', [$pg, $esai], ExamAttempt::STATUS_IN_PROGRESS);
        $attempt->update([
            'skagamap_schedule_id' => 777,
            'device_token' => 'device-lock-1',
        ]);
        $attempt->student->update(['skagamap_kelas_id' => 14]);

        // Siswa 2 belum masuk ujian sama sekali
        Student::create([
            'skagamap_student_id' => 8202,
            'skagamap_user_id' => 3202,
            'nis' => '2024302',
            'nama' => 'Siswa Belum Masuk',
            'skagamap_kelas_id' => 14,
            'kelas_nama' => 'X DPIB',
            'room_nama' => 'Ruang 01',
            'status' => 'aktif',
        ]);

        // Pengawas melihat kedua siswa di ruangnya (termasuk yang Belum Masuk)
        $res = $this->actingAs($observerGuru)->get(route('admin.monitoring.index'));
        $res->assertOk();
        $res->assertSee('Siswa Hadir');
        $res->assertSee('Siswa Belum Masuk');
        $res->assertSee('Belum Masuk');

        // Pengawas BISA reset device siswa di ruang yang diawasi
        $this->actingAs($observerGuru)
            ->post(route('admin.monitoring.attempts.reset-device', $attempt))
            ->assertRedirect();
        $this->assertNull($attempt->fresh()->device_token);

        // Pengawas TIDAK BISA mengoreksi esai milik guru lain
        $this->actingAs($observerGuru)
            ->get(route('admin.monitoring.grade', $attempt))
            ->assertStatus(403);

        // Uji endpoint webhook reset-device dari SkagaMap
        $attempt->update(['device_token' => 'device-lock-2']);
        $this->postJson('/api/cbt/reset-device', ['user_ids' => [3201]])
            ->assertStatus(401);

        $this->withHeaders(['X-CBT-API-KEY' => 'test-webhook-key'])
            ->postJson('/api/cbt/reset-device', ['user_ids' => [3201]])
            ->assertOk()
            ->assertJson(['ok' => true, 'affected' => 1]);

        $this->assertNull($attempt->fresh()->device_token);

        // Uji endpoint webhook sync-settings dari SkagaMap
        $this->withHeaders(['X-CBT-API-KEY' => 'invalid-key'])
            ->postJson('/api/cbt/sync-settings', ['enforce_exam_browser_check' => false])
            ->assertStatus(401);

        $this->withHeaders(['X-CBT-API-KEY' => 'test-webhook-key'])
            ->postJson('/api/cbt/sync-settings', [
                'cbt_enabled' => true,
                'enforce_exam_browser_check' => false,
            ])
            ->assertOk()
            ->assertJson(['ok' => true, 'enforce_exam_browser_check' => false]);

        $this->assertFalse((bool) config('exam.enforce_browser_check'));
    }

    /**
     * @return array{0: ExamPackage, 1: Question, 2: Question}
     */
    protected function createPackageWithPgAndEssay(?int $ownerId = null): array
    {
        $bank = QuestionBank::create([
            'code' => 'BANK-MON-'.uniqid(),
            'title' => 'Bank Soal Monitoring',
            'is_active' => true,
            'created_by' => $ownerId,
        ]);

        $pg = $bank->questions()->create([
            'order_number' => 1,
            'type' => Question::TYPE_PG,
            'content' => 'Pertanyaan PG Monitoring',
            'answer_key' => ['A'],
            'weight' => 2,
        ]);
        foreach (['A', 'B', 'C'] as $i => $lbl) {
            $pg->options()->create([
                'label' => $lbl,
                'content' => "Opsi {$lbl}",
                'is_correct' => $lbl === 'A',
                'order_number' => $i + 1,
            ]);
        }

        $esai = $bank->questions()->create([
            'order_number' => 2,
            'type' => Question::TYPE_ESAI,
            'content' => 'Pertanyaan Esai Monitoring',
            'answer_key' => ['Rubrik'],
            'weight' => 8,
        ]);

        $package = ExamPackage::create([
            'code' => 'PKT-MON-'.uniqid(),
            'title' => 'Paket Monitoring Uji',
            'duration_minutes' => 60,
            'passing_score' => 75,
            'is_active' => true,
            'created_by' => $ownerId,
        ]);
        $package->questionBanks()->attach($bank->id, ['sort_order' => 1]);

        return [$package, $pg, $esai];
    }

    /**
     * @param  array<int, Question>  $questions
     */
    protected function createAttempt(
        ExamPackage $package,
        int $skagamapUserId,
        string $nama,
        string $nis,
        array $questions,
        string $status,
    ): ExamAttempt {
        $user = User::create([
            'skagamap_user_id' => $skagamapUserId,
            'name' => $nama,
            'roles' => ['siswa'],
            'is_active' => true,
        ]);

        $student = Student::create([
            'user_id' => $user->id,
            'skagamap_student_id' => $skagamapUserId + 5000,
            'skagamap_user_id' => $skagamapUserId,
            'nis' => $nis,
            'nama' => $nama,
            'kelas_nama' => 'X DPIB',
            'room_nama' => 'Ruang 01',
        ]);

        $order = array_map(fn (Question $q): array => [
            'question_id' => $q->id,
            'option_order' => $q->options()->pluck('label')->all(),
        ], $questions);

        return ExamAttempt::create([
            'exam_package_id' => $package->id,
            'student_id' => $student->id,
            'user_id' => $user->id,
            'status' => $status,
            'started_at' => now()->subMinutes(20),
            'ends_at' => now()->addMinutes(40),
            'submitted_at' => $status !== ExamAttempt::STATUS_IN_PROGRESS ? now() : null,
            'question_order' => $order,
            'max_score' => 10,
        ]);
    }
}
