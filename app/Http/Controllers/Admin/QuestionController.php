<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuestionController extends Controller
{
    public function create(QuestionBank $questionBank): View
    {
        Gate::authorize('update', $questionBank);

        $nextOrder = ((int) $questionBank->questions()->max('order_number')) + 1;

        return view('admin.questions.form', [
            'bank' => $questionBank,
            'question' => new Question([
                'type' => Question::TYPE_PG,
                'order_number' => $nextOrder,
                'weight' => 1.00,
            ]),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request, QuestionBank $questionBank): RedirectResponse
    {
        Gate::authorize('update', $questionBank);

        $validated = $this->validateQuestion($request);
        $userId = $request->user()?->id;

        DB::transaction(function () use ($request, $questionBank, $validated, $userId): void {
            $imagePath = null;
            if ($request->hasFile('image')) {
                $imagePath = $request->file('image')->store("cbt/questions/{$questionBank->id}", 'public');
            }

            $answerKey = $this->extractAnswerKey($request, $validated['type']);

            $question = $questionBank->questions()->create([
                'order_number' => (int) $validated['order_number'],
                'type' => $validated['type'],
                'content' => HtmlSanitizer::clean($validated['content']),
                'image_path' => $imagePath,
                'answer_key' => $answerKey,
                'weight' => (float) $validated['weight'],
                'explanation' => HtmlSanitizer::clean($validated['explanation'] ?? null) ?: null,
                'source' => 'manual',
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            $this->syncOptions($request, $question, $questionBank->id, $validated['type'], $answerKey);
        });

        return redirect()
            ->route('admin.question-banks.show', $questionBank)
            ->with('success', 'Butir soal berhasil ditambahkan.');
    }

    public function edit(QuestionBank $questionBank, Question $question): View
    {
        Gate::authorize('update', $questionBank);
        abort_unless($question->question_bank_id === $questionBank->id, 404);

        $question->load('options');

        return view('admin.questions.form', [
            'bank' => $questionBank,
            'question' => $question,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, QuestionBank $questionBank, Question $question): RedirectResponse
    {
        Gate::authorize('update', $questionBank);
        abort_unless($question->question_bank_id === $questionBank->id, 404);

        $validated = $this->validateQuestion($request);
        $userId = $request->user()?->id;

        DB::transaction(function () use ($request, $questionBank, $question, $validated, $userId): void {
            $imagePath = $question->image_path;

            if ($request->boolean('remove_image') && $imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
                $imagePath = null;
            }

            if ($request->hasFile('image')) {
                if ($imagePath !== null) {
                    Storage::disk('public')->delete($imagePath);
                }
                $imagePath = $request->file('image')->store("cbt/questions/{$questionBank->id}", 'public');
            }

            $answerKey = $this->extractAnswerKey($request, $validated['type']);

            $question->update([
                'order_number' => (int) $validated['order_number'],
                'type' => $validated['type'],
                'content' => HtmlSanitizer::clean($validated['content']),
                'image_path' => $imagePath,
                'answer_key' => $answerKey,
                'weight' => (float) $validated['weight'],
                'explanation' => HtmlSanitizer::clean($validated['explanation'] ?? null) ?: null,
                'updated_by' => $userId,
            ]);

            $this->syncOptions($request, $question, $questionBank->id, $validated['type'], $answerKey);
        });

        return redirect()
            ->route('admin.question-banks.show', $questionBank)
            ->with('success', 'Butir soal berhasil diperbarui.');
    }

    public function destroy(QuestionBank $questionBank, Question $question): RedirectResponse
    {
        Gate::authorize('update', $questionBank);
        abort_unless($question->question_bank_id === $questionBank->id, 404);

        $question->load('options');

        if ($question->image_path !== null) {
            Storage::disk('public')->delete($question->image_path);
        }

        foreach ($question->options as $option) {
            if ($option->image_path !== null) {
                Storage::disk('public')->delete($option->image_path);
            }
        }

        $question->delete();

        return redirect()
            ->route('admin.question-banks.show', $questionBank)
            ->with('success', 'Butir soal berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateQuestion(Request $request): array
    {
        return $request->validate([
            'order_number' => ['required', 'integer', 'min:1', 'max:9999'],
            'type' => ['required', Rule::in([
                Question::TYPE_PG,
                Question::TYPE_PG_KOMPLEKS,
                Question::TYPE_ISIAN,
                Question::TYPE_ESAI,
            ])],
            'content' => ['required', 'string'],
            'weight' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'image' => ['nullable', 'image', 'max:4096'],
            'explanation' => ['nullable', 'string'],
            'options' => ['nullable', 'array'],
            'options.*.content' => ['nullable', 'string'],
            'options.*.image' => ['nullable', 'image', 'max:4096'],
            'answer_pg' => ['nullable', 'string', 'in:A,B,C,D,E'],
            'answer_pgk' => ['nullable', 'array'],
            'answer_pgk.*' => ['string', 'in:A,B,C,D,E'],
            'answer_text' => ['nullable', 'string'],
        ]);
    }

    /**
     * @return array<int, string>
     */
    protected function extractAnswerKey(Request $request, string $type): array
    {
        if ($type === Question::TYPE_PG) {
            $val = strtoupper(trim((string) $request->input('answer_pg', '')));

            return $val !== '' ? [$val] : [];
        }

        if ($type === Question::TYPE_PG_KOMPLEKS) {
            $vals = array_map(
                fn (mixed $v): string => strtoupper(trim((string) $v)),
                (array) $request->input('answer_pgk', [])
            );

            return array_values(array_unique(array_filter($vals)));
        }

        $rawText = trim((string) $request->input('answer_text', ''));
        if ($rawText === '') {
            return [];
        }

        if ($type === Question::TYPE_ISIAN) {
            $parts = preg_split('/[;\r\n]+/', $rawText) ?: [];

            return array_values(array_filter(array_map('trim', $parts), fn (string $v): bool => $v !== ''));
        }

        return [$rawText];
    }

    /**
     * @param  array<int, string>  $answerKey
     */
    protected function syncOptions(Request $request, Question $question, int $bankId, string $type, array $answerKey): void
    {
        $existingOptions = $question->options()->get()->keyBy('label');

        if (! in_array($type, [Question::TYPE_PG, Question::TYPE_PG_KOMPLEKS], true)) {
            foreach ($existingOptions as $oldOption) {
                if ($oldOption->image_path !== null) {
                    Storage::disk('public')->delete($oldOption->image_path);
                }
            }
            $question->options()->delete();

            return;
        }

        $labels = ['A', 'B', 'C', 'D', 'E'];
        $submitted = (array) $request->input('options', []);
        $keptLabels = [];
        $order = 1;

        foreach ($labels as $label) {
            $row = is_array($submitted[$label] ?? null) ? $submitted[$label] : [];
            $content = HtmlSanitizer::clean($row['content'] ?? null);
            $oldOption = $existingOptions->get($label);
            $imagePath = $oldOption?->image_path;

            if (! empty($row['remove_image']) && $imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
                $imagePath = null;
            }

            if ($request->hasFile("options.{$label}.image")) {
                if ($imagePath !== null) {
                    Storage::disk('public')->delete($imagePath);
                }
                $imagePath = $request->file("options.{$label}.image")->store("cbt/questions/{$bankId}", 'public');
            }

            if ($content === '' && $imagePath === null) {
                if ($oldOption && $oldOption->image_path !== null) {
                    Storage::disk('public')->delete($oldOption->image_path);
                }

                continue;
            }

            $keptLabels[] = $label;
            $question->options()->updateOrCreate(
                ['label' => $label],
                [
                    'content' => $content,
                    'image_path' => $imagePath,
                    'is_correct' => in_array($label, $answerKey, true),
                    'order_number' => $order++,
                ]
            );
        }

        $question->options()->whereNotIn('label', $keptLabels)->delete();
    }
}
