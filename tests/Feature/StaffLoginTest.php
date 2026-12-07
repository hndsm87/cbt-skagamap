<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StaffLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('cbt.skagamap_base_url', 'http://skagamap.test');
        config()->set('cbt.api_key', 'test-api-key');
    }

    public function test_staff_can_login_with_verified_skagamap_credentials(): void
    {
        Http::fake([
            'http://skagamap.test/api/cbt/verify-credentials' => Http::response([
                'ok' => true,
                'user' => [
                    'id' => 12,
                    'name' => 'Panitia Ujian',
                    'nip' => '198802022015011002',
                    'email' => 'panitia@smkn3tgt.sch.id',
                    'roles' => ['panitia_ujian'],
                ],
            ], 200),
            'http://skagamap.test/api/cbt/ping' => Http::response([
                'ok' => true,
                'app' => 'skagamap',
                'server_time' => '2026-12-07T12:00:00+08:00',
                'cbt_enabled' => false,
                'active_session' => null,
            ], 200),
        ]);

        $response = $this->post(route('login.attempt'), [
            'login' => 'panitia@smkn3tgt.sch.id',
            'password' => 'rahasia123',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();

        $user = User::where('skagamap_user_id', 12)->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->isStaff());
    }

    public function test_student_can_login_directly_and_redirect_to_mandiri_portal(): void
    {
        Http::fake([
            'http://skagamap.test/api/cbt/verify-credentials' => Http::response([
                'ok' => true,
                'user' => [
                    'id' => 255,
                    'name' => 'Ahmad Siswa',
                    'nip' => null,
                    'email' => '2026.4990@smkn3tgt.sch.id',
                    'roles' => ['siswa'],
                ],
                'student' => [
                    'id' => 801,
                    'nis' => '2026.4990',
                    'nama' => 'Ahmad Siswa',
                    'kelas_id' => 15,
                    'kelas_nama' => 'X APL',
                    'tingkatan' => 'X',
                    'jurusan_id' => 2,
                ],
            ], 200),
        ]);

        $response = $this->post(route('login.attempt'), [
            'login' => '2026.4990',
            'password' => 'secret',
        ]);

        $response->assertRedirect(route('exam.portal'));
        $this->assertAuthenticated();

        $user = User::where('skagamap_user_id', 255)->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->isStudentOnly());
        $this->assertSame('2026.4990', $user->student?->nis);
    }

    public function test_only_staff_can_access_admin_dashboard(): void
    {
        Http::fake([
            'http://skagamap.test/api/cbt/ping' => Http::response([
                'ok' => true,
                'app' => 'skagamap',
                'server_time' => '2026-12-07T12:00:00+08:00',
                'cbt_enabled' => false,
                'active_session' => null,
            ], 200),
        ]);

        $student = User::create([
            'skagamap_user_id' => 99,
            'name' => 'Siswa',
            'roles' => ['siswa'],
            'is_active' => true,
        ]);

        $this->actingAs($student)->get(route('admin.dashboard'))->assertStatus(403);

        $staff = User::create([
            'skagamap_user_id' => 100,
            'name' => 'Admin CBT',
            'roles' => ['admin'],
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Ikhtisar Master Data CBT');

        $guru = User::create([
            'skagamap_user_id' => 101,
            'name' => 'Guru Umum',
            'roles' => ['guru_umum'],
            'is_active' => true,
        ]);

        $this->actingAs($guru)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Bank Soal Saya')
            ->assertDontSee('Koneksi API SkagaMap')
            ->assertDontSee('Sinkronkan Sekarang');

        $this->actingAs($guru)
            ->post(route('admin.sync'))
            ->assertStatus(403);
    }
}
