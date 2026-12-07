<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamRunnerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('exam.enforce_browser_check', false);
    }

    public function test_student_can_start_autosave_sync_batch_and_submit_with_auto_grading(): void
    {
        [$studentUser, $package, $questions] = $this->createStudentAndMixedPackage(showScore: true);

        // Start exam
        $startRes = $this->actingAs($studentUser)
            ->withSession(['cbt_device_token' => 'device-abc-123'])
            ->post(route('exam.start'), ['exam_package_id' => $package->id]);

        $attempt = ExamAttempt::where('user_id', $studentUser->id)->first();
        $this->assertNotNull($attempt);
        $startRes->assertRedirect(route('exam.attempts.show', $attempt));

        // Exam runner page loads and does NOT leak answer_key
        $runRes = $this->actingAs($studentUser)
            ->withSession(['cbt_device_token' => 'device-abc-123'])
            ->get(route('exam.attempts.show', $attempt));

        $runRes->assertOk();
        $runRes->assertSee($package->title);
        $runRes->assertDontSee('RAHASIA_KUNCI_ISIAN');

        // Autosave PG answer + doubtful flag
        $this->actingAs($studentUser)
            ->postJson(route('exam.attempts.answer', $attempt), [
                'question_id' => $questions['pg']->id,
                'answer' => ['selected' => 'B'],
                'is_doubtful' => true,
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        // Offline recovery batch sync for PGK + Isian + Esai
        $this->actingAs($studentUser)
            ->postJson(route('exam.attempts.sync-batch', $attempt), [
                'items' => [
                    [
                        'question_id' => $questions['pgk']->id,
                        'answer' => ['selected' => ['A', 'C']],
                        'is_doubtful' => false,
                    ],
                    [
                        'question_id' => $questions['isian']->id,
                        'answer' => ['text' => 'rahasia_kunci_isian'],
                        'is_doubtful' => false,
                    ],
                    [
                        'question_id' => $questions['esai']->id,
                        'answer' => ['text' => 'Penjelasan esai siswa.'],
                        'is_doubtful' => false,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJson(['ok' => true, 'synced_count' => 3]);

        // Submit exam
        $submitRes = $this->actingAs($studentUser)
            ->postJson(route('exam.attempts.submit', $attempt), []);

        $submitRes->assertOk()
            ->assertJson([
                'ok' => true,
                'status' => ExamAttempt::STATUS_SUBMITTED,
            ]);

        $attempt->refresh();
        // Weights: PG=1 (correct), PGK=2 (correct), Isian=2 (correct), Esai=5 (ungraded) => objective=5 / max=10 => final=50.00
        $this->assertEquals(5.00, (float) $attempt->objective_score);
        $this->assertEquals(10.00, (float) $attempt->max_score);
        $this->assertEquals(50.00, (float) $attempt->final_score);

        // Result page shows score
        $this->actingAs($studentUser)
            ->get(route('exam.attempts.result', $attempt))
            ->assertOk()
            ->assertSee('50.00');
    }

    public function test_device_lock_blocks_second_device_and_owner_guard_blocks_other_student(): void
    {
        [$studentUser, $package] = $this->createStudentAndMixedPackage(showScore: false);

        $this->actingAs($studentUser)
            ->withSession(['cbt_device_token' => 'device-primary'])
            ->post(route('exam.start'), ['exam_package_id' => $package->id])
            ->assertRedirect();

        $attempt = ExamAttempt::where('user_id', $studentUser->id)->firstOrFail();

        // Different device_token cannot resume
        $this->actingAs($studentUser)
            ->withSession(['cbt_device_token' => 'device-second'])
            ->get(route('exam.attempts.show', $attempt))
            ->assertRedirect(route('exam.entry'))
            ->assertSessionHas('error');

        // Another student gets 403
        $otherStudent = User::create([
            'skagamap_user_id' => 9999,
            'name' => 'Siswa Lain',
            'roles' => ['siswa'],
            'is_active' => true,
        ]);

        $this->actingAs($otherStudent)
            ->get(route('exam.attempts.show', $attempt))
            ->assertStatus(403);
    }

    public function test_expired_attempt_is_auto_finalized_as_timed_out(): void
    {
        [$studentUser, $package, $questions] = $this->createStudentAndMixedPackage(showScore: false);

        $this->actingAs($studentUser)
            ->withSession(['cbt_device_token' => 'device-1'])
            ->post(route('exam.start'), ['exam_package_id' => $package->id]);

        $attempt = ExamAttempt::where('user_id', $studentUser->id)->firstOrFail();

        $this->actingAs($studentUser)
            ->postJson(route('exam.attempts.answer', $attempt), [
                'question_id' => $questions['pg']->id,
                'answer' => ['selected' => 'B'],
                'is_doubtful' => false,
            ])
            ->assertOk();

        // Simulate server time passed ends_at + grace
        $attempt->update(['ends_at' => now()->subMinutes(2)]);

        $this->actingAs($studentUser)
            ->postJson(route('exam.attempts.answer', $attempt), [
                'question_id' => $questions['pg']->id,
                'answer' => ['selected' => 'A'],
                'is_doubtful' => false,
            ])
            ->assertStatus(409)
            ->assertJson(['finished' => true]);

        $attempt->refresh();
        $this->assertSame(ExamAttempt::STATUS_TIMED_OUT, $attempt->status);
        $this->assertEquals(1.00, (float) $attempt->objective_score);

        // Score hidden when show_score_after_submit=false
        $this->actingAs($studentUser)
            ->get(route('exam.attempts.result', $attempt))
            ->assertOk()
            ->assertSee('Dikumpulkan Otomatis')
            ->assertSee('Nilai tidak ditampilkan langsung');
    }

    /**
     * @return array{0: User, 1: ExamPackage, 2: array<string, Question>}
     */
    protected function createStudentAndMixedPackage(bool $showScore): array
    {
        $studentUser = User::create([
            'skagamap_user_id' => 2001,
            'name' => 'Peserta Ujian',
            'roles' => ['siswa'],
            'is_active' => true,
        ]);

        Student::create([
            'user_id' => $studentUser->id,
            'skagamap_student_id' => 701,
            'skagamap_user_id' => 2001,
            'nis' => '2024999',
            'nama' => 'Peserta Ujian',
            'kelas_nama' => 'X DPIB',
            'tingkatan' => 'X',
        ]);

        $bank = QuestionBank::create([
            'code' => 'BANK-RUN-'.uniqid(),
            'title' => 'Bank Soal Runner',
            'is_active' => true,
        ]);

        $pg = $bank->questions()->create([
            'order_number' => 1,
            'type' => Question::TYPE_PG,
            'content' => 'Soal PG 1',
            'answer_key' => ['B'],
            'weight' => 1,
        ]);
        foreach (['A', 'B', 'C', 'D'] as $idx => $label) {
            $pg->options()->create([
                'label' => $label,
                'content' => "Opsi {$label}",
                'is_correct' => $label === 'B',
                'order_number' => $idx + 1,
            ]);
        }

        $pgk = $bank->questions()->create([
            'order_number' => 2,
            'type' => Question::TYPE_PG_KOMPLEKS,
            'content' => 'Soal PGK 2',
            'answer_key' => ['A', 'C'],
            'weight' => 2,
        ]);
        foreach (['A', 'B', 'C', 'D'] as $idx => $label) {
            $pgk->options()->create([
                'label' => $label,
                'content' => "Opsi {$label}",
                'is_correct' => in_array($label, ['A', 'C'], true),
                'order_number' => $idx + 1,
            ]);
        }

        $isian = $bank->questions()->create([
            'order_number' => 3,
            'type' => Question::TYPE_ISIAN,
            'content' => 'Soal Isian 3',
            'answer_key' => ['RAHASIA_KUNCI_ISIAN'],
            'weight' => 2,
        ]);

        $esai = $bank->questions()->create([
            'order_number' => 4,
            'type' => Question::TYPE_ESAI,
            'content' => 'Soal Esai 4',
            'answer_key' => ['Rubrik esai'],
            'weight' => 5,
        ]);

        $package = ExamPackage::create([
            'code' => 'PKT-RUN-'.uniqid(),
            'title' => 'Ujian Simulasi CBT',
            'duration_minutes' => 60,
            'shuffle_questions' => true,
            'shuffle_options' => true,
            'exam_mode' => ExamPackage::MODE_STRICT,
            'passing_score' => 75,
            'show_score_after_submit' => $showScore,
            'is_active' => true,
        ]);

        $package->questionBanks()->attach($bank->id, ['sort_order' => 1]);

        return [$studentUser, $package, compact('pg', 'pgk', 'isian', 'esai')];
    }
}
