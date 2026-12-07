<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\Student;
use App\Models\User;
use App\Services\SkagamapApiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(
        protected SkagamapApiClient $apiClient,
    ) {}

    public function showLoginForm(): View|RedirectResponse
    {
        $user = Auth::user();
        if ($user && $user->isStaff()) {
            return redirect()->route('admin.dashboard');
        }

        if ($user && $user->isStudentOnly()) {
            return redirect()->route('exam.portal');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'login.required' => 'Email, NIP, atau NIS wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $verification = $this->apiClient->verifyCredentials(
            trim($validated['login']),
            $validated['password'],
        );

        if (! $verification['ok'] || ! is_array($verification['user'])) {
            return back()
                ->withInput($request->only('login', 'remember'))
                ->withErrors([
                    'login' => $verification['message'] ?? 'Kredensial tidak valid.',
                ]);
        }

        $remoteUser = $verification['user'];
        $remoteStudent = is_array($verification['student'] ?? null) ? $verification['student'] : null;
        $roles = array_values(array_filter((array) ($remoteUser['roles'] ?? []), 'is_string'));
        $staffRoles = config('cbt.staff_roles', []);
        $isStaff = array_intersect($roles, $staffRoles) !== [];
        $isStudent = in_array('siswa', $roles, true);

        if (! $isStaff && ! $isStudent) {
            return back()
                ->withInput($request->only('login'))
                ->withErrors([
                    'login' => 'Akun Anda tidak memiliki akses ke sistem CBT.',
                ]);
        }

        $skagamapUserId = (int) $remoteUser['id'];
        $email = isset($remoteUser['email']) && $remoteUser['email'] !== '' ? (string) $remoteUser['email'] : null;

        $user = DB::transaction(function () use ($skagamapUserId, $remoteUser, $remoteStudent, $email, $roles, $isStudent): User {
            $existing = User::query()
                ->where('skagamap_user_id', $skagamapUserId)
                ->when($email !== null, fn ($q) => $q->orWhere('email', $email))
                ->first();

            $attributes = [
                'skagamap_user_id' => $skagamapUserId,
                'name' => (string) $remoteUser['name'],
                'nip' => isset($remoteUser['nip']) && $remoteUser['nip'] !== '' ? (string) $remoteUser['nip'] : null,
                'email' => $email,
                'roles' => $roles,
                'is_active' => true,
            ];

            $user = $existing
                ? tap($existing)->update($attributes)
                : User::create($attributes);

            if ($isStudent && $remoteStudent !== null) {
                $this->syncStudentFromVerification($user, $skagamapUserId, $remoteStudent);
            }

            return $user;
        });

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        if (! $isStaff) {
            $request->session()->forget('cbt_active_exam');

            return redirect()->intended(route('exam.portal'));
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    /**
     * @param  array<string, mixed>  $studentData
     */
    protected function syncStudentFromVerification(User $user, int $skagamapUserId, array $studentData): void
    {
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

        $skagamapStudentId = ! empty($studentData['id']) ? (int) $studentData['id'] : null;
        $attributes = [
            'user_id' => $user->id,
            'skagamap_student_id' => $skagamapStudentId,
            'skagamap_user_id' => $skagamapUserId,
            'nis' => isset($studentData['nis']) && $studentData['nis'] !== '' ? (string) $studentData['nis'] : null,
            'nama' => (string) ($studentData['nama'] ?? $user->name),
            'skagamap_kelas_id' => isset($studentData['kelas_id']) ? (int) $studentData['kelas_id'] : null,
            'kelas_nama' => $studentData['kelas_nama'] ?? null,
            'tingkatan' => $studentData['tingkatan'] ?? null,
            'skagamap_jurusan_id' => isset($studentData['jurusan_id']) ? (int) $studentData['jurusan_id'] : null,
            'status' => 'aktif',
        ];

        if ($skagamapStudentId !== null) {
            Student::updateOrCreate(['skagamap_student_id' => $skagamapStudentId], $attributes);
        } else {
            Student::updateOrCreate(['user_id' => $user->id], $attributes);
        }
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
