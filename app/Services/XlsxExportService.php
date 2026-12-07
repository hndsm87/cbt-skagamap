<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class XlsxExportService
{
    /**
     * Buat file Excel (.xlsx) asli dengan 1 atau beberapa worksheet menggunakan ZipArchive bawaan PHP.
     *
     * @param  array<int, array{name: string, headers: array<int, string>, rows: array<int, array<int, string|int|float>>}>  $sheets
     */
    public function generateWorkbook(array $sheets): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'cbt_xlsx_');
        if ($temp === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk export Excel.');
        }

        $xlsxPath = $temp.'.xlsx';
        @rename($temp, $xlsxPath);

        $zip = new ZipArchive;
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal mengemas workbook .xlsx.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml(count($sheets)));
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($sheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml(count($sheets)));
        $zip->addFromString('xl/styles.xml', $this->stylesXml());

        foreach ($sheets as $index => $sheet) {
            $sheetNumber = $index + 1;
            $zip->addFromString(
                "xl/worksheets/sheet{$sheetNumber}.xml",
                $this->worksheetXml($sheet['headers'], $sheet['rows'])
            );
        }

        $zip->close();

        return $xlsxPath;
    }

    protected function contentTypesXml(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides
            .'</Types>';
    }

    protected function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  array<int, array{name: string, headers: array<int, string>, rows: array<int, array<int, string|int|float>>}>  $sheets
     */
    protected function workbookXml(array $sheets): string
    {
        $sheetTags = '';
        foreach ($sheets as $index => $sheet) {
            $id = $index + 1;
            $safeName = htmlspecialchars(mb_substr($this->sanitizeSheetName($sheet['name']), 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sheetTags .= '<sheet name="'.$safeName.'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetTags.'</sheets>'
            .'</workbook>';
    }

    protected function workbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $styleRelId = $sheetCount + 1;
        $rels .= '<Relationship Id="rId'.$styleRelId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels
            .'</Relationships>';
    }

    protected function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF102542"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border/>'
            .'<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float>>  $rows
     */
    protected function worksheetXml(array $headers, array $rows): string
    {
        $rowsXml = '';
        $rowIndex = 1;

        // Header row (style s="1")
        $rowsXml .= $this->buildRowXml($rowIndex++, $headers, 1);

        foreach ($rows as $row) {
            $rowsXml .= $this->buildRowXml($rowIndex++, $row, 0);
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$rowsXml.'</sheetData>'
            .'</worksheet>';
    }

    /**
     * @param  array<int, string|int|float>  $values
     */
    protected function buildRowXml(int $rowIndex, array $values, int $styleIndex): string
    {
        $cells = '';
        foreach (array_values($values) as $colIndex => $val) {
            $cellRef = $this->columnLetter($colIndex).$rowIndex;

            if (is_int($val) || is_float($val)) {
                $cells .= '<c r="'.$cellRef.'" s="'.$styleIndex.'"><v>'.$val.'</v></c>';
            } else {
                $escaped = htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= '<c r="'.$cellRef.'" t="inlineStr" s="'.$styleIndex.'"><is><t xml:space="preserve">'.$escaped.'</t></is></c>';
            }
        }

        return '<row r="'.$rowIndex.'">'.$cells.'</row>';
    }

    protected function columnLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }

    protected function sanitizeSheetName(string $name): string
    {
        return str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name);
    }
}
