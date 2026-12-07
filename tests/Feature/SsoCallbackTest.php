<?php

namespace Tests\Feature;

use App\Models\ExamSchedule;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SsoCallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('cbt.sso_secret', 'test-secret-key-for-cbt-sso');
    }

    public function test_staff_sso_token_logs_in_and_creates_user_jit(): void
    {
        $token = $this->makeSignedToken([
            'iss' => 'skagamap',
            'iat' => time(),
            'exp' => time() + 120,
            'jti' => (string) Str::uuid(),
            'context' => 'staff',
            'user_id' => 5,
            'name' => 'Guru Matematika',
            'email' => 'guru@smkn3tgt.sch.id',
            'nip' => '198501012010011001',
            'roles' => ['guru'],
            'redirect_to' => '/admin',
        ]);

        $response = $this->get(route('sso.callback', ['token' => $token]));

        $response->assertRedirect('/admin');
        $this->assertAuthenticated();

        $user = User::where('skagamap_user_id', 5)->first();
        $this->assertNotNull($user);
        $this->assertSame('Guru Matematika', $user->name);
        $this->assertSame(['guru'], $user->roles);
    }

    public function test_student_sso_token_creates_student_and_exam_context_and_redirects_to_entry(): void
    {
        $token = $this->makeSignedToken([
            'iss' => 'skagamap',
            'iat' => time(),
            'exp' => time() + 120,
            'jti' => (string) Str::uuid(),
            'context' => 'student',
            'user_id' => 1025,
            'name' => 'Budi Santoso',
            'roles' => ['siswa'],
            'student' => [
                'id' => 512,
                'nis' => '2024001',
                'nama' => 'Budi Santoso',
                'kelas_id' => 14,
                'kelas_nama' => 'X DPIB',
                'tingkatan' => 'X',
                'jurusan_id' => 2,
                'room_id' => 1,
                'room_nama' => 'Ruang 01',
            ],
            'exam' => [
                'exam_session_id' => 3,
                'exam_session_nama' => 'ASAS 2026 Ganjil',
                'schedule_id' => 88,
                'mapel_id' => 12,
                'mapel_nama' => 'Matematika',
                'exam_date' => '2026-12-07',
                'start_time' => '07:30',
                'end_time' => '09:30',
                'cbt_exam_code' => 'MTK-X-01',
            ],
        ]);

        $response = $this->get(route('sso.callback', ['token' => $token]));

        $response->assertRedirect(route('exam.entry'));
        $this->assertAuthenticated();

        $student = Student::where('skagamap_student_id', 512)->first();
        $this->assertNotNull($student);
        $this->assertSame('2024001', $student->nis);
        $this->assertSame('Ruang 01', $student->room_nama);

        $schedule = ExamSchedule::where('skagamap_schedule_id', 88)->first();
        $this->assertNotNull($schedule);
        $this->assertSame('MTK-X-01', $schedule->cbt_exam_code);
    }

    public function test_sso_token_is_single_use_and_rejects_replay(): void
    {
        $token = $this->makeSignedToken([
            'iss' => 'skagamap',
            'iat' => time(),
            'exp' => time() + 120,
            'jti' => 'single-use-jti-123',
            'context' => 'staff',
            'user_id' => 9,
            'name' => 'Operator Ujian',
            'email' => 'operator@smkn3tgt.sch.id',
            'roles' => ['operator_ujian'],
        ]);

        $this->get(route('sso.callback', ['token' => $token]))->assertRedirect('/admin');

        $secondAttempt = $this->get(route('sso.callback', ['token' => $token]));
        $secondAttempt->assertStatus(403);
        $secondAttempt->assertSee('sudah pernah digunakan');
    }

    public function test_expired_sso_token_is_rejected(): void
    {
        $token = $this->makeSignedToken([
            'iss' => 'skagamap',
            'iat' => time() - 300,
            'exp' => time() - 10,
            'jti' => (string) Str::uuid(),
            'context' => 'staff',
            'user_id' => 9,
            'name' => 'Operator Ujian',
            'roles' => ['operator_ujian'],
        ]);

        $response = $this->get(route('sso.callback', ['token' => $token]));

        $response->assertStatus(403);
        $response->assertSee('kedaluwarsa');
        $this->assertGuest();
    }

    public function test_tampered_sso_signature_is_rejected(): void
    {
        $token = $this->makeSignedToken([
            'iss' => 'skagamap',
            'iat' => time(),
            'exp' => time() + 120,
            'jti' => (string) Str::uuid(),
            'context' => 'staff',
            'user_id' => 9,
            'name' => 'Operator Ujian',
            'roles' => ['operator_ujian'],
        ]);

        $tampered = $token.'x';

        $this->get(route('sso.callback', ['token' => $tampered]))->assertStatus(403);
        $this->assertGuest();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function makeSignedToken(array $payload): string
    {
        $encodedPayload = rtrim(strtr(base64_encode((string) json_encode($payload)), '+/', '-_'), '=');
        $rawSig = hash_hmac('sha256', $encodedPayload, (string) config('cbt.sso_secret'), true);
        $encodedSig = rtrim(strtr(base64_encode($rawSig), '+/', '-_'), '=');

        return $encodedPayload.'.'.$encodedSig;
    }
}
