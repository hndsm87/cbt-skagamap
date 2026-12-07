<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class DocxTemplateGenerator
{
    public function createTemplateFile(): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'cbt_tpl_');
        if ($tempPath === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk template .docx.');
        }

        $docxPath = $tempPath.'.docx';
        @rename($tempPath, $docxPath);

        $zip = new ZipArchive;
        if ($zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal mengemas arsip template .docx.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('word/_rels/document.xml.rels', $this->documentRelsXml());
        $zip->addFromString('word/document.xml', $this->documentXml());
        $zip->close();

        return $docxPath;
    }

    protected function contentTypesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
    <Default Extension="xml" ContentType="application/xml"/>
    <Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
</Types>
XML;
    }

    protected function rootRelsXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
</Relationships>
XML;
    }

    protected function documentRelsXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
</Relationships>
XML;
    }

    protected function documentXml(): string
    {
        $lines = [
            'TEMPLATE IMPORT SOAL CBT SKAGA',
            'Petunjuk singkat:',
            '1. Setiap soal wajib diawali tag [SOAL]. Teks sebelum [SOAL] pertama diabaikan.',
            '2. Gunakan [TIPE: PG], [TIPE: PGK] (PG Kompleks), [TIPE: ISIAN], atau [TIPE: ESAI].',
            '3. Rumus matematika gunakan format LaTeX: $...$ untuk inline atau $$...$$ untuk baris baru.',
            '4. Gambar dapat ditempel langsung (Copy-Paste / Insert Picture) di bawah [SOAL] atau di dalam opsi [A]..[E].',
            '',
            '[SOAL]',
            '[TIPE: PG]',
            '[BOBOT: 1]',
            'Diketahui persamaan linear $2x + 5 = 15$. Nilai $x$ yang memenuhi persamaan tersebut adalah ...',
            '[A] 3',
            '[B] 4',
            '[C] 5',
            '[D] 6',
            '[E] 7',
            '[KUNCI: C]',
            '[PEMBAHASAN] $2x = 15 - 5 = 10$, sehingga $x = 5$.',
            '',
            '[SOAL]',
            '[TIPE: PGK]',
            '[BOBOT: 2]',
            'Manakah dari pernyataan berikut yang termasuk bilangan prima? (Pilih lebih dari satu jawaban benar)',
            '[A] 2',
            '[B] 4',
            '[C] 5',
            '[D] 9',
            '[E] 11',
            '[KUNCI: A, C, E]',
            '',
            '[SOAL]',
            '[TIPE: ISIAN]',
            '[BOBOT: 2]',
            'Ibu kota Provinsi Kalimantan Timur adalah ...',
            '[KUNCI: Samarinda; Kota Samarinda]',
            '',
            '[SOAL]',
            '[TIPE: ESAI]',
            '[BOBOT: 5]',
            'Jelaskan perbedaan antara memori primer (RAM) dan penyimpanan sekunder (SSD/HDD) pada sistem komputer!',
            '[KUNCI: RAM bersifat volatile untuk pemrosesan aktif yang cepat, sedangkan SSD/HDD bersifat non-volatile untuk penyimpanan data permanen.]',
        ];

        $paragraphs = '';
        foreach ($lines as $line) {
            $escaped = htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $paragraphs .= '<w:p><w:r><w:t xml:space="preserve">'.$escaped.'</w:t></w:r></w:p>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:body>'.$paragraphs.'<w:sectPr/></w:body>'
            .'</w:document>';
    }
}
