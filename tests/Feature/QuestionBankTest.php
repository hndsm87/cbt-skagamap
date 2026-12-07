<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuestionBankTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_create_question_bank_and_all_question_types(): void
    {
        Storage::fake('public');

        $mapel = MataPelajaran::create([
            'skagamap_id' => 12,
            'nama_mapel' => 'Matematika',
            'kode_mapel' => 'MTK',
        ]);

        $guru = User::create([
            'skagamap_user_id' => 10,
            'name' => 'Guru A',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $this->actingAs($guru)
            ->post(route('admin.question-banks.store'), [
                'code' => 'mtk-x-01',
                'title' => 'Bank Soal Matematika X',
                'skagamap_mapel_id' => $mapel->skagamap_id,
                'tingkatan' => 'X',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $bank = QuestionBank::where('code', 'MTK-X-01')->first();
        $this->assertNotNull($bank);
        $this->assertSame($guru->id, $bank->created_by);

        $this->actingAs($guru)
            ->post(route('admin.question-banks.questions.store', $bank), [
                'order_number' => 1,
                'type' => Question::TYPE_PG,
                'content' => 'Hitung nilai $2^3 + 1$!',
                'weight' => 1,
                'image' => UploadedFile::fake()->image('grafik.png', 200, 120),
                'answer_pg' => 'B',
                'options' => [
                    'A' => ['content' => '7'],
                    'B' => ['content' => '9'],
                    'C' => ['content' => '10'],
                    'D' => ['content' => '12'],
                ],
            ])
            ->assertRedirect(route('admin.question-banks.show', $bank));

        $pgQuestion = $bank->questions()->first();
        $this->assertNotNull($pgQuestion);
        $this->assertSame(['B'], $pgQuestion->answer_key);
        $this->assertNotNull($pgQuestion->image_path);
        Storage::disk('public')->assertExists($pgQuestion->image_path);
        $this->assertCount(4, $pgQuestion->options);
        $this->assertTrue($pgQuestion->options()->where('label', 'B')->first()->is_correct);

        $this->actingAs($guru)
            ->post(route('admin.question-banks.questions.store', $bank), [
                'order_number' => 2,
                'type' => Question::TYPE_ISIAN,
                'content' => 'Ibu kota Kaltim adalah ...',
                'weight' => 2,
                'answer_text' => 'Samarinda; Kota Samarinda',
            ])
            ->assertRedirect(route('admin.question-banks.show', $bank));

        $isian = $bank->questions()->where('order_number', 2)->first();
        $this->assertSame(['Samarinda', 'Kota Samarinda'], $isian->answer_key);
    }

    public function test_role_privileges_for_superadmin_other_teacher_and_operator(): void
    {
        $guruA = User::create([
            'skagamap_user_id' => 21,
            'name' => 'Guru A',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $guruB = User::create([
            'skagamap_user_id' => 22,
            'name' => 'Guru B',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $operator = User::create([
            'skagamap_user_id' => 23,
            'name' => 'Operator',
            'roles' => ['operator_ujian'],
            'is_active' => true,
        ]);

        $superadmin = User::create([
            'skagamap_user_id' => 24,
            'name' => 'Superadmin',
            'roles' => ['superadmin'],
            'is_active' => true,
        ]);

        $bank = QuestionBank::create([
            'code' => 'PRIVAT-A',
            'title' => 'Bank Privat Guru A',
            'is_shared' => false,
            'is_active' => true,
            'created_by' => $guruA->id,
        ]);

        // Guru B tidak boleh akses bank privat milik Guru A
        $this->actingAs($guruB)->get(route('admin.question-banks.show', $bank))->assertStatus(403);
        $this->actingAs($guruB)->get(route('admin.question-banks.edit', $bank))->assertStatus(403);

        // Operator hanya read-only
        $this->actingAs($operator)->get(route('admin.question-banks.show', $bank))->assertOk();
        $this->actingAs($operator)->get(route('admin.question-banks.edit', $bank))->assertStatus(403);
        $this->actingAs($operator)->get(route('admin.question-banks.create'))->assertStatus(403);

        // Superadmin dapat melihat, mengedit, dan menghapus bank soal milik siapa pun
        $this->actingAs($superadmin)->get(route('admin.question-banks.show', $bank))->assertOk();
        $this->actingAs($superadmin)->get(route('admin.question-banks.edit', $bank))->assertOk();
        $this->actingAs($superadmin)->delete(route('admin.question-banks.destroy', $bank))
            ->assertRedirect(route('admin.question-banks.index'));
        $this->assertDatabaseMissing('question_banks', ['id' => $bank->id]);
    }
}
