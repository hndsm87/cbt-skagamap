<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnsureExamBrowserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('exam.enforce_browser_check', true);
    }

    public function test_regular_browser_is_blocked_from_exam_entry(): void
    {
        $studentUser = User::create([
            'skagamap_user_id' => 1025,
            'name' => 'Siswa Uji',
            'roles' => ['siswa'],
            'is_active' => true,
        ]);

        $response = $this->actingAs($studentUser)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0.0.0'])
            ->get(route('exam.entry'));

        $response->assertStatus(403);
        $response->assertSee('Aplikasi Ujian Resmi');
    }

    public function test_skagamap_general_portal_app_is_explicitly_blocked(): void
    {
        $studentUser = User::create([
            'skagamap_user_id' => 1025,
            'name' => 'Siswa Uji',
            'roles' => ['siswa'],
            'is_active' => true,
        ]);

        $response = $this->actingAs($studentUser)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 SkagaMap/1.0',
                'X-Requested-With' => 'id.sch.smkn3tgt.map',
            ])
            ->get(route('exam.entry'));

        $response->assertStatus(403);
        $response->assertSee('Portal Umum Tidak Diizinkan');
    }

    public function test_official_exam_package_and_seb_are_allowed(): void
    {
        $studentUser = User::create([
            'skagamap_user_id' => 1025,
            'name' => 'Siswa Uji',
            'roles' => ['siswa'],
            'is_active' => true,
        ]);

        $this->actingAs($studentUser)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 Linux Android',
                'X-Requested-With' => 'com.rdeveloper.skagatgtexam',
            ])
            ->get(route('exam.entry'))
            ->assertOk();

        $this->actingAs($studentUser)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 SEB/3.6'])
            ->get(route('exam.entry'))
            ->assertOk();

        $this->actingAs($studentUser)
            ->withHeaders(['User-Agent' => 'SkagaExamKiosk/2.1'])
            ->get(route('exam.entry'))
            ->assertOk();
    }
}
