<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class QuestionImportDocxTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_download_docx_template(): void
    {
        $guru = User::create([
            'skagamap_user_id' => 30,
            'name' => 'Guru Template',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $response = $this->actingAs($guru)->get(route('admin.question-banks.template-docx'));

        $response->assertOk();
        $response->assertHeader('content-disposition', 'attachment; filename=template-import-soal-cbt.docx');
    }

    public function test_docx_import_extracts_text_math_and_images_then_commits_to_bank(): void
    {
        Storage::fake('public');

        $guru = User::create([
            'skagamap_user_id' => 31,
            'name' => 'Guru Import',
            'roles' => ['guru'],
            'is_active' => true,
        ]);

        $bank = QuestionBank::create([
            'code' => 'IMPORT-01',
            'title' => 'Bank Import Word',
            'is_active' => true,
            'created_by' => $guru->id,
        ]);

        $docxPath = $this->buildSampleDocxWithImage();

        try {
            $uploaded = new UploadedFile(
                $docxPath,
                'soal-uji.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true
            );

            $previewResponse = $this->actingAs($guru)->post(route('admin.question-banks.import.preview', $bank), [
                'docx_file' => $uploaded,
            ]);

            $previewResponse->assertOk();
            $previewResponse->assertSee('Draft #1');
            $previewResponse->assertSee('Draft #2');
            $previewResponse->assertSee('Draft #3');

            $sessionData = collect(session()->all())
                ->first(fn (mixed $value, string $key): bool => str_starts_with($key, "cbt_docx_import:{$bank->id}:"));

            $this->assertIsArray($sessionData);
            $batchId = $sessionData['batch_id'];
            $this->assertSame(1, $sessionData['images_count']);
            $this->assertCount(3, $sessionData['questions']);

            $stagingFiles = Storage::disk('public')->files("cbt/import-staging/{$batchId}");
            $this->assertCount(1, $stagingFiles);

            $commitResponse = $this->actingAs($guru)->post(route('admin.question-banks.import.commit', $bank), [
                'batch_id' => $batchId,
                'selected' => [1, 2, 3],
            ]);

            $commitResponse->assertRedirect(route('admin.question-banks.show', $bank));

            $questions = $bank->questions()->with('options')->get();
            $this->assertCount(3, $questions);

            $q1 = $questions[0];
            $this->assertSame(Question::TYPE_PG, $q1->type);
            $this->assertSame(['B'], $q1->answer_key);
            $this->assertStringContainsString('/storage/cbt/questions/'.$bank->id.'/', $q1->content);
            $this->assertStringContainsString('$x^2 + 1$', $q1->content);
            $this->assertCount(4, $q1->options);

            $q2 = $questions[1];
            $this->assertSame(Question::TYPE_PG_KOMPLEKS, $q2->type);
            $this->assertSame(['A', 'C'], $q2->answer_key);

            $q3 = $questions[2];
            $this->assertSame(Question::TYPE_ISIAN, $q3->type);
            $this->assertSame(['Samarinda', 'Kota Samarinda'], $q3->answer_key);

            $this->assertEmpty(Storage::disk('public')->files("cbt/import-staging/{$batchId}"));
            $this->assertCount(1, Storage::disk('public')->files("cbt/questions/{$bank->id}"));
        } finally {
            @unlink($docxPath);
        }
    }

    protected function buildSampleDocxWithImage(): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'test_docx_');
        $docxPath = $temp.'.docx';
        @rename($temp, $docxPath);

        $png1x1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aF3kAAAAASUVORK5CYII=');

        $relsXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rIdImage1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/image1.png"/>
</Relationships>
XML;

        $documentXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
            xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
            xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">
    <w:body>
        <w:p><w:r><w:t>[SOAL]</w:t></w:r></w:p>
        <w:p><w:r><w:t>[TIPE: PG]</w:t></w:r></w:p>
        <w:p><w:r><w:t>Perhatikan gambar dan rumus $x^2 + 1$ berikut:</w:t></w:r></w:p>
        <w:p><w:r><w:drawing><a:blip r:embed="rIdImage1"/></w:drawing></w:r></w:p>
        <w:p><w:r><w:t>[A] Satu</w:t></w:r></w:p>
        <w:p><w:r><w:t>[B] Dua</w:t></w:r></w:p>
        <w:p><w:r><w:t>[C] Tiga</w:t></w:r></w:p>
        <w:p><w:r><w:t>[D] Empat</w:t></w:r></w:p>
        <w:p><w:r><w:t>[KUNCI: B]</w:t></w:r></w:p>

        <w:p><w:r><w:t>[SOAL]</w:t></w:r></w:p>
        <w:p><w:r><w:t>[TIPE: PGK]</w:t></w:r></w:p>
        <w:p><w:r><w:t>[BOBOT: 2]</w:t></w:r></w:p>
        <w:p><w:r><w:t>Pilih dua bilangan genap:</w:t></w:r></w:p>
        <w:p><w:r><w:t>[A] 2</w:t></w:r></w:p>
        <w:p><w:r><w:t>[B] 3</w:t></w:r></w:p>
        <w:p><w:r><w:t>[C] 4</w:t></w:r></w:p>
        <w:p><w:r><w:t>[KUNCI: A, C]</w:t></w:r></w:p>

        <w:p><w:r><w:t>[SOAL]</w:t></w:r></w:p>
        <w:p><w:r><w:t>[TIPE: ISIAN]</w:t></w:r></w:p>
        <w:p><w:r><w:t>Ibu kota Provinsi Kalimantan Timur adalah ...</w:t></w:r></w:p>
        <w:p><w:r><w:t>[KUNCI: Samarinda; Kota Samarinda]</w:t></w:r></w:p>
    </w:body>
</w:document>
XML;

        $zip = new ZipArchive;
        $zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/_rels/document.xml.rels', $relsXml);
        $zip->addFromString('word/document.xml', $documentXml);
        $zip->addFromString('word/media/image1.png', $png1x1);
        $zip->close();

        return $docxPath;
    }
}
