<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionOption;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeacherMandiriScheduleTest extends TestCase
{
    use RefreshDatabase;

    private function signSsoPayload(array $claims): string
    {
        $secret = 'mandiri-sso-secret';
        config()->set('cbt.sso_secret', $secret);

        $payload = array_merge([
            'iss' => 'skagamap',
            'iat' => time(),
            'exp' => time() + 120,
            'jti' => (string) Str::uuid(),
        ], $claims);

        $encode = fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $encodedPayload = $encode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $sig = $encode(hash_hmac('sha256', $encodedPayload, $secret, true));

        return $encodedPayload.'.'.$sig;
    }

    private function seedBankWithQuestion(User $owner, int $mapelId = 5): QuestionBank
    {
        MataPelajaran::create([
            'skagamap_id' => $mapelId,
            'nama_mapel' => 'Informatika',
            'kode_mapel' => 'INF',
        ]);

        $bank = QuestionBank::create([
            'code' => 'INF-BANK-01',
            'title' => 'Bank Informatika',
            'skagamap_mapel_id' => $mapelId,
            'tingkatan' => 'X',
            'is_shared' => false,
            'is_active' => true,
            'created_by' => $owner->id,
        ]);

        $question = Question::create([
            'question_bank_id' => $bank->id,
            'order_number' => 1,
            'type' => Question::TYPE_PG,
            'content' => '<p>Apa kepanjangan CPU?</p>',
            'weight' => 10,
        ]);

        QuestionOption::create([
            'question_id' => $question->id,
            'label' => 'A',
            'content' => '<p>Central Processing Unit</p>',
            'is_correct' => true,
            'order_number' => 1,
        ]);
        QuestionOption::create([
            'question_id' => $question->id,
            'label' => 'B',
            'content' => '<p>Central Power Unit</p>',
            'is_correct' => false,
            'order_number' => 2,
        ]);

        return $bank;
    }

    public function test_teacher_can_create_mandiri_package_for_class_and_individual_students(): void
    {
        $guru = User::create([
            'skagamap_user_id' => 50,
            'name' => 'Guru Informatika',
            'roles' => ['guru_umum'],
            'is_active' => true,
        ]);

        $kelasA = Kelas::create(['skagamap_id' => 10, 'nama' => 'X APL', 'tingkatan' => 'X']);
        $kelasB = Kelas::create(['skagamap_id' => 11, 'nama' => 'X TAV', 'tingkatan' => 'X']);

        $studentRemedial = Student::create([
            'skagamap_student_id' => 901,
            'skagamap_user_id' => 9010,
            'nis' => '2026.9001',
            'nama' => 'Budi Remedial',
            'skagamap_kelas_id' => $kelasB->skagamap_id,
            'kelas_nama' => 'X TAV',
            'tingkatan' => 'X',
            'status' => 'aktif',
        ]);

        $bank = $this->seedBankWithQuestion($guru);

        $response = $this->actingAs($guru)->post(route('admin.exam-packages.store'), [
            'schedule_mode' => ExamPackage::SCHEDULE_MANDIRI,
            'skagamap_mapel_id' => $bank->skagamap_mapel_id,
            'tingkatan' => 'X',
            'duration_minutes' => 45,
            'exam_mode' => ExamPackage::MODE_TERJADWAL,
            'passing_score' => 75,
            'starts_at' => now()->subMinutes(10)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHours(2)->format('Y-m-d\TH:i'),
            'access_token' => 'UH1INF',
            'question_banks' => [$bank->id],
            'kelas_ids' => [$kelasA->skagamap_id],
            'student_ids' => [$studentRemedial->id],
            'is_active' => '1',
        ]);

        $package = ExamPackage::query()->latest('id')->first();
        $this->assertNotNull($package);
        $response->assertRedirect(route('admin.exam-packages.show', $package));

        $this->assertTrue($package->isMandiri());
        $this->assertFalse($package->require_exam_browser);
        $this->assertSame('UH1INF', $package->access_token);
        $this->assertSame([$kelasA->skagamap_id], $package->targetKelasIds());
        $this->assertSame([$studentRemedial->id], $package->targetStudentIds());
    }

    public function test_mandiri_package_validates_token_window_and_participant_targets(): void
    {
        $guru = User::create([
            'skagamap_user_id' => 51,
            'name' => 'Guru Matematika',
            'roles' => ['guru_umum'],
            'is_active' => true,
        ]);

        $bank = $this->seedBankWithQuestion($guru, 6);

        $response = $this->actingAs($guru)
            ->from(route('admin.exam-packages.create'))
            ->post(route('admin.exam-packages.store'), [
                'schedule_mode' => ExamPackage::SCHEDULE_MANDIRI,
                'duration_minutes' => 30,
                'exam_mode' => ExamPackage::MODE_TERJADWAL,
                'passing_score' => 75,
                'question_banks' => [$bank->id],
                'starts_at' => now()->addHour()->format('Y-m-d\TH:i'),
                'ends_at' => now()->format('Y-m-d\TH:i'),
                'access_token' => '',
            ]);

        $response->assertSessionHasErrors(['ends_at', 'access_token', 'kelas_ids']);
    }

    public function test_student_sso_portal_and_browser_allowed_mandiri_exam_flow(): void
    {
        config()->set('exam.enforce_browser_check', true);

        $guru = User::create([
            'skagamap_user_id' => 52,
            'name' => 'Guru Pengampu',
            'roles' => ['guru_umum'],
            'is_active' => true,
        ]);

        Kelas::create(['skagamap_id' => 20, 'nama' => 'X DPIB', 'tingkatan' => 'X']);
        Kelas::create(['skagamap_id' => 21, 'nama' => 'X TAB', 'tingkatan' => 'X']);

        $bank = $this->seedBankWithQuestion($guru, 7);

        $package = ExamPackage::create([
            'code' => 'UH-DPIB-01',
            'title' => 'Ulangan Harian DPIB',
            'skagamap_mapel_id' => 7,
            'tingkatan' => 'X',
            'duration_minutes' => 60,
            'exam_mode' => ExamPackage::MODE_TERJADWAL,
            'schedule_mode' => ExamPackage::SCHEDULE_MANDIRI,
            'require_exam_browser' => false,
            'starts_at' => now()->subMinutes(15),
            'ends_at' => now()->addHour(),
            'access_token' => 'Kuis2026',
            'passing_score' => 75,
            'show_score_after_submit' => true,
            'is_active' => true,
            'created_by' => $guru->id,
        ]);
        $package->questionBanks()->attach($bank->id, ['sort_order' => 1]);
        DB::table('exam_package_kelas')->insert([
            'exam_package_id' => $package->id,
            'skagamap_kelas_id' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Siswa kelas lain masuk via student_portal SSO -> tidak melihat paket kelas 20
        $otherToken = $this->signSsoPayload([
            'context' => 'student_portal',
            'user_id' => 8801,
            'name' => 'Siswa TAB',
            'roles' => ['siswa'],
            'student' => [
                'id' => 5001,
                'nis' => '2026.0001',
                'nama' => 'Siswa TAB',
                'kelas_id' => 21,
                'kelas_nama' => 'X TAB',
                'tingkatan' => 'X',
            ],
        ]);

        $this->get(route('sso.callback', ['token' => $otherToken]))
            ->assertRedirect('/exam/portal');

        $this->get(route('exam.portal'))
            ->assertOk()
            ->assertDontSee('UH-DPIB-01');

        $this->post(route('exam.portal.unlock', $package), ['token' => 'Kuis2026'])
            ->assertRedirect(route('exam.portal'))
            ->assertSessionHas('error');

        $this->post(route('logout'));

        // 2. Siswa kelas X DPIB masuk via student_portal SSO (browser biasa, enforce_browser_check=true)
        $dpibToken = $this->signSsoPayload([
            'context' => 'student_portal',
            'user_id' => 8802,
            'name' => 'Siswa DPIB',
            'roles' => ['siswa'],
            'student' => [
                'id' => 5002,
                'nis' => '2026.0002',
                'nama' => 'Siswa DPIB',
                'kelas_id' => 20,
                'kelas_nama' => 'X DPIB',
                'tingkatan' => 'X',
            ],
        ]);

        $this->get(route('sso.callback', ['token' => $dpibToken]))
            ->assertRedirect('/exam/portal');

        $this->get(route('exam.portal'))
            ->assertOk()
            ->assertSee('UH-DPIB-01');

        // Token salah ditolak
        $this->from(route('exam.portal'))
            ->post(route('exam.portal.unlock', $package), ['token' => 'SALAH'])
            ->assertRedirect(route('exam.portal'))
            ->assertSessionHas('error');

        // Token benar (case-insensitive) berhasil membuka gerbang entry dari browser biasa
        $this->post(route('exam.portal.unlock', $package), ['token' => 'kuis2026'])
            ->assertRedirect(route('exam.entry', ['exam_package_id' => $package->id]));

        $this->get(route('exam.entry', ['exam_package_id' => $package->id]))
            ->assertOk()
            ->assertSee('Ulangan Harian DPIB');

        // Mulai & kerjakan soal dari browser biasa (walau enforce_browser_check=true)
        $startRes = $this->post(route('exam.start'), ['exam_package_id' => $package->id]);
        $attempt = ExamAttempt::query()->latest('id')->first();
        $this->assertNotNull($attempt);
        $startRes->assertRedirect(route('exam.attempts.show', $attempt));

        $this->get(route('exam.attempts.show', $attempt))
            ->assertOk()
            ->assertSee('Apa kepanjangan CPU?');
    }

    public function test_mandiri_package_with_require_exam_browser_blocks_ordinary_browser(): void
    {
        config()->set('exam.enforce_browser_check', true);

        $guru = User::create([
            'skagamap_user_id' => 53,
            'name' => 'Guru Ketat',
            'roles' => ['guru_umum'],
            'is_active' => true,
        ]);

        Kelas::create(['skagamap_id' => 30, 'nama' => 'XI RPL', 'tingkatan' => 'XI']);
        $studentUser = User::create([
            'skagamap_user_id' => 8803,
            'name' => 'Siswa RPL',
            'roles' => ['siswa'],
            'is_active' => true,
        ]);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'skagamap_student_id' => 5003,
            'skagamap_user_id' => 8803,
            'nis' => '2026.0003',
            'nama' => 'Siswa RPL',
            'skagamap_kelas_id' => 30,
            'kelas_nama' => 'XI RPL',
            'tingkatan' => 'XI',
            'status' => 'aktif',
        ]);

        $bank = $this->seedBankWithQuestion($guru, 8);
        $package = ExamPackage::create([
            'code' => 'UH-STRICT-01',
            'title' => 'UH Ketat ExamBrowser',
            'skagamap_mapel_id' => 8,
            'tingkatan' => 'XI',
            'duration_minutes' => 45,
            'exam_mode' => ExamPackage::MODE_STRICT,
            'schedule_mode' => ExamPackage::SCHEDULE_MANDIRI,
            'require_exam_browser' => true,
            'starts_at' => now()->subMinutes(5),
            'ends_at' => now()->addHour(),
            'access_token' => 'STRICT1',
            'passing_score' => 75,
            'is_active' => true,
            'created_by' => $guru->id,
        ]);
        $package->questionBanks()->attach($bank->id, ['sort_order' => 1]);
        $package->targetStudents()->attach($student->id);

        $this->actingAs($studentUser)
            ->post(route('exam.portal.unlock', $package), ['token' => 'STRICT1'])
            ->assertStatus(403);

        // SkagaMap APK dalam Normal Mode (SkagaMap-WebView) tetap diblokir
        $this->actingAs($studentUser)
            ->withHeaders([
                'X-Requested-With' => 'id.sch.smkn3tgt.map',
                'User-Agent' => 'Mozilla/5.0 AppleWebKit/537.36 SkagaMap-WebView',
            ])
            ->post(route('exam.portal.unlock', $package), ['token' => 'STRICT1'])
            ->assertStatus(403);

        // SkagaMap APK dalam Exam Mode (SkagaExamKiosk/2.0 tanpa SkagaMap-WebView) diizinkan
        $this->actingAs($studentUser)
            ->withHeaders([
                'X-Requested-With' => 'id.sch.smkn3tgt.map',
                'User-Agent' => 'Mozilla/5.0 AppleWebKit/537.36 SkagaExamKiosk/2.0',
            ])
            ->post(route('exam.portal.unlock', $package), ['token' => 'STRICT1'])
            ->assertRedirect(route('exam.entry', ['exam_package_id' => $package->id]));
    }
}
