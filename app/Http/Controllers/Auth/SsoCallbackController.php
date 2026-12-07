<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ExamRoom;
use App\Models\ExamSchedule;
use App\Models\ExamSession;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\Student;
use App\Models\User;
use App\Services\SsoTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SsoCallbackController extends Controller
{
    public function __construct(
        protected SsoTokenService $ssoTokenService,
    ) {}

    public function __invoke(Request $request): RedirectResponse|Response
    {
        $token = (string) $request->query('token', '');

        if ($token === '') {
            return response()->view('errors.sso-failed', [
                'message' => 'Parameter token SSO tidak ditemukan.',
            ], 400);
        }

        try {
            $payload = $this->ssoTokenService->verifyAndConsume($token);
        } catch (InvalidArgumentException $exception) {
            return response()->view('errors.sso-failed', [
                'message' => $exception->getMessage(),
            ], 403);
        }

        if ($payload['context'] === 'staff') {
            return $this->handleStaff($request, $payload);
        }

        return $this->handleStudent($request, $payload, $payload['context'] === 'student_portal');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleStaff(Request $request, array $payload): RedirectResponse|Response
    {
        $skagamapUserId = isset($payload['user_id']) ? (int) $payload['user_id'] : 0;
        $roles = array_values(array_filter((array) ($payload['roles'] ?? []), 'is_string'));
        $staffRoles = config('cbt.staff_roles', []);

        $hasStaffRole = array_intersect($roles, $staffRoles) !== [];
        if ($skagamapUserId <= 0 || ! $hasStaffRole) {
            return response()->view('errors.sso-failed', [
                'message' => 'Akun Anda tidak memiliki hak akses staf/guru untuk portal admin CBT.',
            ], 403);
        }

        $email = isset($payload['email']) && $payload['email'] !== '' ? (string) $payload['email'] : null;

        $user = DB::transaction(function () use ($skagamapUserId, $payload, $email, $roles): User {
            $existing = User::query()
                ->where('skagamap_user_id', $skagamapUserId)
                ->when($email !== null, fn ($q) => $q->orWhere('email', $email))
                ->first();

            $attributes = [
                'skagamap_user_id' => $skagamapUserId,
                'name' => (string) ($payload['name'] ?? 'Staf CBT'),
                'email' => $email,
                'nip' => isset($payload['nip']) && $payload['nip'] !== '' ? (string) $payload['nip'] : null,
                'roles' => $roles,
                'is_active' => true,
                'last_sso_at' => now(),
            ];

            if ($existing) {
                $existing->update($attributes);

                return $existing;
            }

            return User::create($attributes);
        });

        Auth::login($user);
        $request->session()->regenerate();

        $redirectTo = $this->sanitizeRedirectPath($payload['redirect_to'] ?? null);

        return redirect()->to($redirectTo);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleStudent(Request $request, array $payload, bool $isPortal = false): RedirectResponse|Response
    {
        $skagamapUserId = isset($payload['user_id']) ? (int) $payload['user_id'] : 0;
        if ($skagamapUserId <= 0) {
            return response()->view('errors.sso-failed', [
                'message' => 'Identitas pengguna siswa pada token SSO tidak valid.',
            ], 403);
        }

        $studentData = is_array($payload['student'] ?? null) ? $payload['student'] : [];
        $examData = is_array($payload['exam'] ?? null) ? $payload['exam'] : [];
        $roles = array_values(array_filter((array) ($payload['roles'] ?? ['siswa']), 'is_string'));

        [$user, $student] = DB::transaction(function () use ($skagamapUserId, $payload, $studentData, $examData, $roles): array {
            if (! empty($studentData['kelas_id']) && ! empty($studentData['kelas_nama'])) {
                Kelas::updateOrCreate(
                    ['skagamap_id' => (int) $studentData['kelas_id']],
                    [
                        'nama' => (string) $studentData['kelas_nama'],
                        'tingkatan' => (string) ($studentData['tingkatan'] ?? ''),
                        'skagamap_jurusan_id' => isset($studentData['jurusan_id']) ? (int) $studentData['jurusan_id'] : null,
                    ]
                );
            }

            if (! empty($studentData['room_id']) && ! empty($studentData['room_nama'])) {
                ExamRoom::updateOrCreate(
                    ['skagamap_id' => (int) $studentData['room_id']],
                    ['nama_ruang' => (string) $studentData['room_nama']]
                );
            }

            if (! empty($examData['exam_session_id']) && ! empty($examData['exam_session_nama'])) {
                ExamSession::updateOrCreate(
                    ['skagamap_id' => (int) $examData['exam_session_id']],
                    [
                        'nama_ujian' => (string) $examData['exam_session_nama'],
                        'is_aktif' => true,
                    ]
                );
            }

            if (! empty($examData['mapel_id']) && ! empty($examData['mapel_nama'])) {
                MataPelajaran::updateOrCreate(
                    ['skagamap_id' => (int) $examData['mapel_id']],
                    ['nama_mapel' => (string) $examData['mapel_nama']]
                );
            }

            if (! empty($examData['schedule_id'])) {
                ExamSchedule::updateOrCreate(
                    ['skagamap_schedule_id' => (int) $examData['schedule_id']],
                    [
                        'skagamap_exam_session_id' => isset($examData['exam_session_id']) ? (int) $examData['exam_session_id'] : null,
                        'exam_date' => $examData['exam_date'] ?? null,
                        'start_time' => $examData['start_time'] ?? null,
                        'end_time' => $examData['end_time'] ?? null,
                        'skagamap_class_id' => isset($studentData['kelas_id']) ? (int) $studentData['kelas_id'] : null,
                        'class_nama' => $studentData['kelas_nama'] ?? null,
                        'tingkatan' => $studentData['tingkatan'] ?? null,
                        'skagamap_mapel_id' => isset($examData['mapel_id']) ? (int) $examData['mapel_id'] : null,
                        'mapel_nama' => $examData['mapel_nama'] ?? null,
                        'skagamap_room_id' => isset($studentData['room_id']) ? (int) $studentData['room_id'] : null,
                        'room_nama' => $studentData['room_nama'] ?? null,
                        'cbt_exam_code' => $examData['cbt_exam_code'] ?? null,
                    ]
                );
            }

            $user = User::query()->where('skagamap_user_id', $skagamapUserId)->first();
            $displayName = (string) ($studentData['nama'] ?? $payload['name'] ?? 'Peserta Ujian');

            if ($user) {
                $mergedRoles = array_values(array_unique([...($user->roles ?? []), ...$roles]));
                $user->update([
                    'name' => $displayName,
                    'roles' => $mergedRoles,
                    'is_active' => true,
                    'last_sso_at' => now(),
                ]);
            } else {
                $user = User::create([
                    'skagamap_user_id' => $skagamapUserId,
                    'name' => $displayName,
                    'roles' => $roles !== [] ? $roles : ['siswa'],
                    'is_active' => true,
                    'last_sso_at' => now(),
                ]);
            }

            $skagamapStudentId = ! empty($studentData['id']) ? (int) $studentData['id'] : null;
            $studentAttributes = [
                'user_id' => $user->id,
                'skagamap_student_id' => $skagamapStudentId,
                'skagamap_user_id' => $skagamapUserId,
                'nis' => isset($studentData['nis']) && $studentData['nis'] !== '' ? (string) $studentData['nis'] : null,
                'nama' => $displayName,
                'skagamap_kelas_id' => isset($studentData['kelas_id']) ? (int) $studentData['kelas_id'] : null,
                'kelas_nama' => $studentData['kelas_nama'] ?? null,
                'tingkatan' => $studentData['tingkatan'] ?? null,
                'skagamap_jurusan_id' => isset($studentData['jurusan_id']) ? (int) $studentData['jurusan_id'] : null,
                'skagamap_room_id' => isset($studentData['room_id']) ? (int) $studentData['room_id'] : null,
                'room_nama' => $studentData['room_nama'] ?? null,
                'status' => 'aktif',
            ];

            if ($skagamapStudentId !== null) {
                $student = Student::updateOrCreate(
                    ['skagamap_student_id' => $skagamapStudentId],
                    $studentAttributes
                );
            } else {
                $student = Student::updateOrCreate(
                    ['user_id' => $user->id],
                    $studentAttributes
                );
            }

            return [$user, $student];
        });

        Auth::login($user);
        $request->session()->regenerate();

        if ($isPortal) {
            $request->session()->forget('cbt_active_exam');
            $redirectTo = $this->sanitizeRedirectPath($payload['redirect_to'] ?? null, route('exam.portal'));

            return redirect()->to($redirectTo);
        }

        $request->session()->put('cbt_active_exam', [
            'student_id' => $student->id,
            'exam_session_id' => $examData['exam_session_id'] ?? null,
            'exam_session_nama' => $examData['exam_session_nama'] ?? null,
            'schedule_id' => $examData['schedule_id'] ?? null,
            'mapel_id' => $examData['mapel_id'] ?? null,
            'mapel_nama' => $examData['mapel_nama'] ?? null,
            'exam_date' => $examData['exam_date'] ?? null,
            'start_time' => $examData['start_time'] ?? null,
            'end_time' => $examData['end_time'] ?? null,
            'cbt_exam_code' => $examData['cbt_exam_code'] ?? null,
        ]);

        return redirect()->route('exam.entry');
    }

    protected function sanitizeRedirectPath(mixed $path, ?string $fallback = null): string
    {
        $default = $fallback ?? route('admin.dashboard');

        if (! is_string($path) || $path === '') {
            return $default;
        }

        $trimmed = trim($path);
        if (! str_starts_with($trimmed, '/') || str_starts_with($trimmed, '//')) {
            return $default;
        }

        return $trimmed;
    }
}
