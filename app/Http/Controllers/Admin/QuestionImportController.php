<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Services\DocxQuestionParser;
use App\Services\DocxTemplateGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class QuestionImportController extends Controller
{
    public function showForm(QuestionBank $questionBank): View
    {
        Gate::authorize('update', $questionBank);

        return view('admin.question-banks.import', [
            'bank' => $questionBank,
            'preview' => null,
        ]);
    }

    public function downloadTemplate(DocxTemplateGenerator $generator): BinaryFileResponse
    {
        Gate::authorize('viewAny', QuestionBank::class);

        $filePath = $generator->createTemplateFile();

        return response()
            ->download($filePath, 'template-import-soal-cbt.docx')
            ->deleteFileAfterSend(true);
    }

    public function preview(Request $request, QuestionBank $questionBank, DocxQuestionParser $parser): View|RedirectResponse
    {
        Gate::authorize('update', $questionBank);

        $request->validate([
            'docx_file' => ['required', 'file', 'mimes:docx', 'max:20480'],
        ], [
            'docx_file.required' => 'Pilih file Word (.docx) terlebih dahulu.',
            'docx_file.mimes' => 'Format file harus berupa dokumen Word (.docx).',
            'docx_file.max' => 'Ukuran file maksimal 20 MB.',
        ]);

        try {
            $uploadedPath = $request->file('docx_file')->getRealPath();
            if ($uploadedPath === false) {
                throw new \RuntimeException('File upload sementara tidak terbaca.');
            }

            $parsed = $parser->parse($uploadedPath);
        } catch (Throwable $exception) {
            return back()->with('error', 'Gagal memproses file .docx: '.$exception->getMessage());
        }

        if ($parsed['questions'] === []) {
            Storage::disk('public')->deleteDirectory("cbt/import-staging/{$parsed['batch_id']}");

            return back()->with('error', 'Tidak ada blok [SOAL] yang ditemukan di dokumen Word. Pastikan setiap soal diawali tag [SOAL].');
        }

        $sessionKey = "cbt_docx_import:{$questionBank->id}:{$parsed['batch_id']}";
        $request->session()->put($sessionKey, $parsed);

        return view('admin.question-banks.import', [
            'bank' => $questionBank,
            'preview' => $parsed,
        ]);
    }

    public function commit(Request $request, QuestionBank $questionBank): RedirectResponse
    {
        Gate::authorize('update', $questionBank);

        $validated = $request->validate([
            'batch_id' => ['required', 'string'],
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['integer'],
            'overrides' => ['nullable', 'array'],
        ], [
            'selected.required' => 'Pilih minimal satu butir soal untuk disimpan.',
        ]);

        $batchId = $validated['batch_id'];
        $sessionKey = "cbt_docx_import:{$questionBank->id}:{$batchId}";
        $parsed = $request->session()->get($sessionKey);

        if (! is_array($parsed) || empty($parsed['questions'])) {
            return redirect()
                ->route('admin.question-banks.import.form', $questionBank)
                ->with('error', 'Sesi preview import tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang file .docx.');
        }

        $selectedNumbers = array_map('intval', $validated['selected']);
        $overrides = (array) ($validated['overrides'] ?? []);
        $userId = $request->user()?->id;

        $savedCount = DB::transaction(function () use ($questionBank, $parsed, $selectedNumbers, $overrides, $batchId, $userId): int {
            $nextOrder = ((int) $questionBank->questions()->max('order_number')) + 1;
            $count = 0;

            foreach ($parsed['questions'] as $item) {
                $number = (int) $item['number'];
                if (! in_array($number, $selectedNumbers, true)) {
                    continue;
                }

                $itemOverride = is_array($overrides[$number] ?? null) ? $overrides[$number] : [];
                $type = $this->sanitizeType($itemOverride['type'] ?? $item['type']);
                $weight = max(0.01, (float) ($itemOverride['weight'] ?? $item['weight']));
                $answerKey = $this->resolveOverriddenAnswerKey($type, $itemOverride['answer_key'] ?? null, $item['answer_key']);

                $content = $this->promoteStagingImages((string) $item['content'], $batchId, $questionBank->id);
                $explanation = $item['explanation'] !== null
                    ? $this->promoteStagingImages((string) $item['explanation'], $batchId, $questionBank->id)
                    : null;

                $question = $questionBank->questions()->create([
                    'order_number' => $nextOrder++,
                    'type' => $type,
                    'content' => $content,
                    'answer_key' => $answerKey,
                    'weight' => $weight,
                    'explanation' => $explanation,
                    'source' => 'docx',
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);

                if (in_array($type, [Question::TYPE_PG, Question::TYPE_PG_KOMPLEKS], true)) {
                    foreach ($item['options'] as $option) {
                        $optionContent = $this->promoteStagingImages((string) $option['content'], $batchId, $questionBank->id);
                        $question->options()->create([
                            'label' => $option['label'],
                            'content' => $optionContent,
                            'is_correct' => in_array($option['label'], $answerKey, true),
                            'order_number' => $option['order_number'],
                        ]);
                    }
                }

                $count++;
            }

            return $count;
        });

        Storage::disk('public')->deleteDirectory("cbt/import-staging/{$batchId}");
        $request->session()->forget($sessionKey);

        return redirect()
            ->route('admin.question-banks.show', $questionBank)
            ->with('success', "{$savedCount} butir soal berhasil diimport dari dokumen Word.");
    }

    protected function promoteStagingImages(string $html, string $batchId, int $bankId): string
    {
        $stagingPrefix = "/storage/cbt/import-staging/{$batchId}/";
        if (! str_contains($html, $stagingPrefix)) {
            return $html;
        }

        return (string) preg_replace_callback(
            '#/storage/cbt/import-staging/'.preg_quote($batchId, '#').'/([A-Za-z0-9._-]+)#',
            function (array $matches) use ($batchId, $bankId): string {
                $filename = $matches[1];
                $from = "cbt/import-staging/{$batchId}/{$filename}";
                $to = "cbt/questions/{$bankId}/{$filename}";

                if (Storage::disk('public')->exists($from)) {
                    if (! Storage::disk('public')->exists($to)) {
                        Storage::disk('public')->move($from, $to);
                    }

                    return '/storage/'.$to;
                }

                return $matches[0];
            },
            $html
        );
    }

    protected function sanitizeType(mixed $raw): string
    {
        $allowed = [
            Question::TYPE_PG,
            Question::TYPE_PG_KOMPLEKS,
            Question::TYPE_ISIAN,
            Question::TYPE_ESAI,
        ];

        return in_array($raw, $allowed, true) ? $raw : Question::TYPE_PG;
    }

    /**
     * @param  array<int, string>  $fallback
     * @return array<int, string>
     */
    protected function resolveOverriddenAnswerKey(string $type, ?string $rawOverride, array $fallback): array
    {
        if ($rawOverride === null) {
            return $fallback;
        }

        $trimmed = trim($rawOverride);
        if ($trimmed === '') {
            return [];
        }

        if ($type === Question::TYPE_PG) {
            return preg_match('/([A-E])/i', $trimmed, $m) ? [strtoupper($m[1])] : [];
        }

        if ($type === Question::TYPE_PG_KOMPLEKS) {
            preg_match_all('/[A-E]/i', $trimmed, $matches);

            return array_values(array_unique(array_map('strtoupper', $matches[0] ?? [])));
        }

        if ($type === Question::TYPE_ISIAN) {
            $parts = preg_split('/[;|]/', $trimmed) ?: [];

            return array_values(array_filter(array_map('trim', $parts), fn (string $v): bool => $v !== ''));
        }

        return [$trimmed];
    }
}
