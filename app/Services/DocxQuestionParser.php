<?php

namespace App\Services;

use App\Models\Question;
use App\Support\HtmlSanitizer;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class DocxQuestionParser
{
    protected const W_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    protected const R_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    protected const A_NS = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    protected const M_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/math';

    /**
     * Parse file .docx menjadi daftar soal terstruktur siap preview.
     *
     * @return array{
     *     batch_id: string,
     *     questions: array<int, array<string, mixed>>,
     *     warnings_count: int,
     *     images_count: int
     * }
     */
    public function parse(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('File .docx tidak dapat dibuka. Pastikan file merupakan dokumen Word (.docx) yang valid.');
        }

        try {
            $documentXml = $zip->getFromName('word/document.xml');
            if ($documentXml === false) {
                throw new RuntimeException('Struktur word/document.xml tidak ditemukan di dalam file .docx.');
            }

            $relsXml = $zip->getFromName('word/_rels/document.xml.rels');
            $relationships = $this->parseRelationships($relsXml !== false ? $relsXml : '');

            $batchId = (string) Str::uuid();
            $extractedMedia = $this->extractMedia($zip, $relationships, $batchId);

            $blocks = $this->extractDocumentBlocks($documentXml, $extractedMedia);
            $parsedQuestions = $this->parseBlocksIntoQuestions($blocks);

            $warningsCount = collect($parsedQuestions)
                ->filter(fn (array $q): bool => $q['warnings'] !== [])
                ->count();

            return [
                'batch_id' => $batchId,
                'questions' => $parsedQuestions,
                'warnings_count' => $warningsCount,
                'images_count' => count($extractedMedia),
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array<string, string>
     */
    protected function parseRelationships(string $relsXml): array
    {
        if ($relsXml === '') {
            return [];
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($relsXml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return [];
        }

        $map = [];
        foreach ($dom->getElementsByTagName('Relationship') as $rel) {
            if (! $rel instanceof DOMElement) {
                continue;
            }

            $id = $rel->getAttribute('Id');
            $target = $rel->getAttribute('Target');
            $type = $rel->getAttribute('Type');

            if ($id !== '' && $target !== '' && str_contains($type, '/image')) {
                $normalizedTarget = 'word/'.ltrim(str_replace('\\', '/', $target), '/');
                $normalizedTarget = preg_replace('#^word/word/#', 'word/', $normalizedTarget) ?? $normalizedTarget;
                $map[$id] = $normalizedTarget;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $relationships
     * @return array<string, string> Map rId => public /storage/... URL
     */
    protected function extractMedia(ZipArchive $zip, array $relationships, string $batchId): array
    {
        $mediaUrls = [];
        $allowedExtensions = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'];

        foreach ($relationships as $rId => $zipEntryPath) {
            $binary = $zip->getFromName($zipEntryPath);
            if ($binary === false) {
                continue;
            }

            $ext = strtolower(pathinfo($zipEntryPath, PATHINFO_EXTENSION));
            if (! in_array($ext, $allowedExtensions, true)) {
                continue;
            }

            $filename = Str::random(16).'.'.$ext;
            $storagePath = "cbt/import-staging/{$batchId}/{$filename}";

            Storage::disk('public')->put($storagePath, $binary);
            $mediaUrls[$rId] = '/storage/'.$storagePath;
        }

        return $mediaUrls;
    }

    /**
     * @param  array<string, string>  $mediaUrls
     * @return array<int, array{kind: string, text: string, html: string}>
     */
    protected function extractDocumentBlocks(string $documentXml, array $mediaUrls): array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($documentXml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw new RuntimeException('Konten XML pada dokumen Word tidak dapat dibaca.');
        }

        $body = $dom->getElementsByTagNameNS(self::W_NS, 'body')->item(0);
        if (! $body instanceof DOMElement) {
            return [];
        }

        $blocks = [];
        foreach ($body->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->namespaceURI === self::W_NS && $child->localName === 'p') {
                $rendered = $this->renderParagraph($child, $mediaUrls);
                if (trim($rendered['text']) !== '' || str_contains($rendered['html'], '<img')) {
                    $blocks[] = [
                        'kind' => 'p',
                        'text' => trim($rendered['text']),
                        'html' => $rendered['html'],
                    ];
                }
            } elseif ($child->namespaceURI === self::W_NS && $child->localName === 'tbl') {
                $tableHtml = $this->renderTable($child, $mediaUrls);
                if ($tableHtml !== '') {
                    $blocks[] = [
                        'kind' => 'tbl',
                        'text' => '',
                        'html' => $tableHtml,
                    ];
                }
            }
        }

        return $blocks;
    }

    /**
     * @param  array<string, string>  $mediaUrls
     * @return array{text: string, html: string}
     */
    protected function renderParagraph(DOMElement $paragraph, array $mediaUrls): array
    {
        $plainText = '';
        $htmlParts = '';

        foreach ($paragraph->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->namespaceURI === self::W_NS && $child->localName === 'r') {
                $runResult = $this->renderRun($child, $mediaUrls);
                $plainText .= $runResult['text'];
                $htmlParts .= $runResult['html'];
            } elseif ($child->namespaceURI === self::W_NS && $child->localName === 'hyperlink') {
                foreach ($child->childNodes as $subChild) {
                    if ($subChild instanceof DOMElement && $subChild->namespaceURI === self::W_NS && $subChild->localName === 'r') {
                        $runResult = $this->renderRun($subChild, $mediaUrls);
                        $plainText .= $runResult['text'];
                        $htmlParts .= $runResult['html'];
                    }
                }
            } elseif ($child->namespaceURI === self::M_NS && ($child->localName === 'oMath' || $child->localName === 'oMathPara')) {
                $mathText = $this->extractMathText($child);
                if ($mathText !== '') {
                    $plainText .= $mathText;
                    $htmlParts .= e($mathText);
                }
            }
        }

        $html = $htmlParts !== '' ? '<p>'.$htmlParts.'</p>' : '';

        return [
            'text' => $plainText,
            'html' => $html,
        ];
    }

    /**
     * @param  array<string, string>  $mediaUrls
     * @return array{text: string, html: string}
     */
    protected function renderRun(DOMElement $run, array $mediaUrls): array
    {
        $isBold = false;
        $isItalic = false;
        $isUnderline = false;
        $vertAlign = null;

        $rPr = $this->firstChildByLocalName($run, self::W_NS, 'rPr');
        if ($rPr instanceof DOMElement) {
            $isBold = $this->hasWordToggle($rPr, 'b');
            $isItalic = $this->hasWordToggle($rPr, 'i');
            $underlineNode = $this->firstChildByLocalName($rPr, self::W_NS, 'u');
            if ($underlineNode instanceof DOMElement && $underlineNode->getAttributeNS(self::W_NS, 'val') !== 'none') {
                $isUnderline = true;
            }
            $vertNode = $this->firstChildByLocalName($rPr, self::W_NS, 'vertAlign');
            if ($vertNode instanceof DOMElement) {
                $vertAlign = $vertNode->getAttributeNS(self::W_NS, 'val') ?: $vertNode->getAttribute('w:val');
            }
        }

        $plainText = '';
        $html = '';

        foreach ($run->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->namespaceURI === self::W_NS && $child->localName === 't') {
                $text = $child->textContent;
                $plainText .= $text;
                $segment = e($text);

                if ($vertAlign === 'superscript') {
                    $segment = '<sup>'.$segment.'</sup>';
                } elseif ($vertAlign === 'subscript') {
                    $segment = '<sub>'.$segment.'</sub>';
                }
                if ($isUnderline) {
                    $segment = '<u>'.$segment.'</u>';
                }
                if ($isItalic) {
                    $segment = '<em>'.$segment.'</em>';
                }
                if ($isBold) {
                    $segment = '<strong>'.$segment.'</strong>';
                }

                $html .= $segment;
            } elseif ($child->namespaceURI === self::W_NS && $child->localName === 'br') {
                $plainText .= "\n";
                $html .= '<br>';
            } elseif ($child->namespaceURI === self::W_NS && $child->localName === 'tab') {
                $plainText .= ' ';
                $html .= ' ';
            } elseif ($child->namespaceURI === self::W_NS && ($child->localName === 'drawing' || $child->localName === 'pict')) {
                $rIds = $this->extractImageRelationshipIds($child);
                foreach ($rIds as $rId) {
                    if (isset($mediaUrls[$rId])) {
                        $src = e($mediaUrls[$rId]);
                        $html .= '<img src="'.$src.'" alt="Gambar soal">';
                    }
                }
            }
        }

        return [
            'text' => $plainText,
            'html' => $html,
        ];
    }

    /**
     * @param  array<string, string>  $mediaUrls
     */
    protected function renderTable(DOMElement $table, array $mediaUrls): string
    {
        $rowsHtml = '';

        foreach ($table->childNodes as $row) {
            if (! $row instanceof DOMElement || $row->namespaceURI !== self::W_NS || $row->localName !== 'tr') {
                continue;
            }

            $cellsHtml = '';
            foreach ($row->childNodes as $cell) {
                if (! $cell instanceof DOMElement || $cell->namespaceURI !== self::W_NS || $cell->localName !== 'tc') {
                    continue;
                }

                $cellInner = '';
                foreach ($cell->childNodes as $cellChild) {
                    if ($cellChild instanceof DOMElement && $cellChild->namespaceURI === self::W_NS && $cellChild->localName === 'p') {
                        $p = $this->renderParagraph($cellChild, $mediaUrls);
                        $cellInner .= $p['html'];
                    }
                }

                $cellsHtml .= '<td>'.$cellInner.'</td>';
            }

            if ($cellsHtml !== '') {
                $rowsHtml .= '<tr>'.$cellsHtml.'</tr>';
            }
        }

        return $rowsHtml !== '' ? '<table><tbody>'.$rowsHtml.'</tbody></table>' : '';
    }

    /**
     * @return array<int, string>
     */
    protected function extractImageRelationshipIds(DOMElement $container): array
    {
        $ids = [];

        foreach ($container->getElementsByTagNameNS(self::A_NS, 'blip') as $blip) {
            if ($blip instanceof DOMElement) {
                $embed = $blip->getAttributeNS(self::R_NS, 'embed') ?: $blip->getAttribute('r:embed');
                if ($embed !== '') {
                    $ids[] = $embed;
                }
            }
        }

        foreach ($container->getElementsByTagName('imagedata') as $vmlImage) {
            if ($vmlImage instanceof DOMElement) {
                $rId = $vmlImage->getAttributeNS(self::R_NS, 'id') ?: $vmlImage->getAttribute('r:id');
                if ($rId !== '') {
                    $ids[] = $rId;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    protected function extractMathText(DOMNode $mathNode): string
    {
        $buffer = '';
        if ($mathNode instanceof DOMElement) {
            foreach ($mathNode->getElementsByTagNameNS(self::M_NS, 't') as $tNode) {
                $buffer .= $tNode->textContent;
            }
        }

        return trim($buffer);
    }

    /**
     * @param  array<int, array{kind: string, text: string, html: string}>  $blocks
     * @return array<int, array<string, mixed>>
     */
    protected function parseBlocksIntoQuestions(array $blocks): array
    {
        $items = [];
        $current = null;
        $activeSection = 'stem';

        $flush = function () use (&$current, &$items): void {
            if ($current === null) {
                return;
            }

            $items[] = $this->finalizeQuestionItem($current, count($items) + 1);
            $current = null;
        };

        foreach ($blocks as $block) {
            $text = $block['text'];
            $html = $block['html'];

            if ($block['kind'] === 'p' && preg_match('/^\[SOAL(?:\s+[^\]]*)?\]\s*(.*)$/is', $text, $match)) {
                $flush();
                $current = $this->emptyQuestionDraft();
                $activeSection = 'stem';

                $inlineAfterTag = trim($match[1]);
                $cleanedHtml = $this->stripLeadingTagFromParagraphHtml($html, '/\[SOAL(?:\s+[^\]]*)?\]\s*/i');
                if ($inlineAfterTag !== '' || str_contains($cleanedHtml, '<img')) {
                    $current['stem_html'][] = $cleanedHtml;
                }

                continue;
            }

            if ($current === null) {
                continue;
            }

            if ($block['kind'] === 'p' && preg_match('/^\[TIPE\s*:\s*([^\]]+)\]\s*(.*)$/is', $text, $match)) {
                $current['raw_type'] = strtoupper(trim($match[1]));
                $remainder = trim($match[2]);
                if ($remainder !== '') {
                    $current['stem_html'][] = '<p>'.e($remainder).'</p>';
                }

                continue;
            }

            if ($block['kind'] === 'p' && preg_match('/^\[BOBOT\s*:\s*([0-9]+(?:[.,][0-9]+)?)\]\s*$/i', $text, $match)) {
                $current['weight'] = (float) str_replace(',', '.', $match[1]);

                continue;
            }

            if ($block['kind'] === 'p' && preg_match('/^\[KUNCI\s*:\s*([^\]]*)\]\s*$/is', $text, $match)) {
                $current['raw_key'] = trim($match[1]);

                continue;
            }

            if ($block['kind'] === 'p' && preg_match('/^\[PEMBAHASAN\]\s*(.*)$/is', $text, $match)) {
                $activeSection = 'explanation';
                $cleanedHtml = $this->stripLeadingTagFromParagraphHtml($html, '/\[PEMBAHASAN\]\s*/i');
                if (trim($match[1]) !== '' || str_contains($cleanedHtml, '<img')) {
                    $current['explanation_html'][] = $cleanedHtml;
                }

                continue;
            }

            if ($block['kind'] === 'p' && preg_match('/^\[([A-E])(?:[.)])?\]\s*(.*)$/is', $text, $match)) {
                $label = strtoupper($match[1]);
                $activeSection = 'option:'.$label;
                $cleanedHtml = $this->stripLeadingTagFromParagraphHtml($html, '/\[([A-E])(?:[.)])?\]\s*/i');

                if (! isset($current['options'][$label])) {
                    $current['options'][$label] = [];
                }
                if (trim($match[2]) !== '' || str_contains($cleanedHtml, '<img')) {
                    $current['options'][$label][] = $cleanedHtml;
                }

                continue;
            }

            if ($activeSection === 'stem') {
                $current['stem_html'][] = $html;
            } elseif ($activeSection === 'explanation') {
                $current['explanation_html'][] = $html;
            } elseif (str_starts_with($activeSection, 'option:')) {
                $label = substr($activeSection, 7);
                $current['options'][$label][] = $html;
            }
        }

        $flush();

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptyQuestionDraft(): array
    {
        return [
            'raw_type' => null,
            'weight' => 1.0,
            'raw_key' => null,
            'stem_html' => [],
            'options' => [],
            'explanation_html' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    protected function finalizeQuestionItem(array $draft, int $number): array
    {
        $optionsCount = count($draft['options']);
        $type = $this->resolveQuestionType($draft['raw_type'], $optionsCount);
        $content = HtmlSanitizer::clean(implode("\n", $draft['stem_html']));
        $explanation = HtmlSanitizer::clean(implode("\n", $draft['explanation_html']));

        $rawKey = $draft['raw_key'];
        $answerKey = $this->parseAnswerKey($type, $rawKey);

        $options = [];
        $order = 1;
        foreach ($draft['options'] as $label => $htmlParts) {
            $options[] = [
                'label' => $label,
                'content' => HtmlSanitizer::clean(implode("\n", $htmlParts)),
                'is_correct' => in_array($label, $answerKey, true),
                'order_number' => $order++,
            ];
        }

        $warnings = [];
        if (trim(strip_tags($content)) === '' && ! str_contains($content, '<img')) {
            $warnings[] = 'Teks/gambar soal kosong.';
        }

        if (in_array($type, [Question::TYPE_PG, Question::TYPE_PG_KOMPLEKS], true)) {
            if (count($options) < 2) {
                $warnings[] = 'Soal pilihan ganda memiliki kurang dari 2 opsi.';
            }
            if ($answerKey === []) {
                $warnings[] = 'Kunci jawaban [KUNCI: ...] belum terdeteksi.';
            } else {
                $optionLabels = array_column($options, 'label');
                foreach ($answerKey as $keyLabel) {
                    if (! in_array($keyLabel, $optionLabels, true)) {
                        $warnings[] = "Kunci {$keyLabel} tidak cocok dengan opsi yang tersedia.";
                    }
                }
            }
        } elseif ($type === Question::TYPE_ISIAN && $answerKey === []) {
            $warnings[] = 'Kunci jawaban isian singkat kosong.';
        }

        return [
            'number' => $number,
            'type' => $type,
            'weight' => max(0.01, (float) $draft['weight']),
            'content' => $content,
            'options' => $options,
            'answer_key' => $answerKey,
            'explanation' => $explanation !== '' ? $explanation : null,
            'warnings' => $warnings,
        ];
    }

    protected function resolveQuestionType(?string $rawType, int $optionsCount): string
    {
        if ($rawType !== null) {
            $normalized = strtoupper(str_replace([' ', '-'], '_', trim($rawType)));

            return match ($normalized) {
                'PG', 'PILIHAN_GANDA' => Question::TYPE_PG,
                'PGK', 'PG_KOMPLEKS', 'KOMPLEKS', 'MCMA' => Question::TYPE_PG_KOMPLEKS,
                'ISIAN', 'ISIAN_SINGKAT', 'SHORT' => Question::TYPE_ISIAN,
                'ESAI', 'ESSAY', 'URAIAN' => Question::TYPE_ESAI,
                default => $optionsCount >= 2 ? Question::TYPE_PG : Question::TYPE_ESAI,
            };
        }

        return $optionsCount >= 2 ? Question::TYPE_PG : Question::TYPE_ESAI;
    }

    /**
     * @return array<int, string>
     */
    protected function parseAnswerKey(string $type, ?string $rawKey): array
    {
        if ($rawKey === null || trim($rawKey) === '') {
            return [];
        }

        if ($type === Question::TYPE_PG) {
            if (preg_match('/([A-E])/i', $rawKey, $match)) {
                return [strtoupper($match[1])];
            }

            return [];
        }

        if ($type === Question::TYPE_PG_KOMPLEKS) {
            preg_match_all('/[A-E]/i', $rawKey, $matches);
            $labels = array_map('strtoupper', $matches[0] ?? []);

            return array_values(array_unique($labels));
        }

        if ($type === Question::TYPE_ISIAN) {
            $variants = preg_split('/[;|]/', $rawKey) ?: [];

            return array_values(array_filter(array_map('trim', $variants), fn (string $v): bool => $v !== ''));
        }

        return [trim($rawKey)];
    }

    protected function stripLeadingTagFromParagraphHtml(string $html, string $pattern): string
    {
        $stripped = preg_replace(
            '/^(<p[^>]*>(?:\s*<(?:strong|em|u|span)[^>]*>)*)\s*'.substr($pattern, 1, strrpos($pattern, '/') - 1).'/iu',
            '$1',
            $html,
            1
        );

        return $stripped ?? $html;
    }

    protected function firstChildByLocalName(DOMElement $element, string $ns, string $localName): ?DOMElement
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === $ns && $child->localName === $localName) {
                return $child;
            }
        }

        return null;
    }

    protected function hasWordToggle(DOMElement $rPr, string $localName): bool
    {
        $node = $this->firstChildByLocalName($rPr, self::W_NS, $localName);
        if (! $node instanceof DOMElement) {
            return false;
        }

        $val = $node->getAttributeNS(self::W_NS, 'val') ?: $node->getAttribute('w:val');

        return ! in_array(strtolower($val), ['0', 'false', 'off'], true);
    }
}
