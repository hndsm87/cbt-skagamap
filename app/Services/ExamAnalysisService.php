<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\Question;
use Illuminate\Support\Collection;

class ExamAnalysisService
{
    /**
     * Hitung analisis butir soal (tingkat kesukaran, daya beda, dan sebaran opsi) untuk suatu paket ujian.
     *
     * @return array{
     *     attempt_count: int,
     *     average_score: float,
     *     highest_score: float,
     *     lowest_score: float,
     *     items: array<int, array<string, mixed>>
     * }
     */
    public function analyzePackage(ExamPackage $package): array
    {
        $attempts = ExamAttempt::query()
            ->where('exam_package_id', $package->id)
            ->whereIn('status', [ExamAttempt::STATUS_SUBMITTED, ExamAttempt::STATUS_TIMED_OUT])
            ->with('answers')
            ->orderByDesc('final_score')
            ->get();

        $attemptCount = $attempts->count();
        if ($attemptCount === 0) {
            return [
                'attempt_count' => 0,
                'average_score' => 0.0,
                'highest_score' => 0.0,
                'lowest_score' => 0.0,
                'items' => [],
            ];
        }

        $scores = $attempts->pluck('final_score')->map(fn (mixed $v): float => (float) $v);

        // Kelompok atas 27% dan bawah 27% untuk Daya Beda (minimal 4 peserta agar bermakna)
        $groupSize = $attemptCount >= 4 ? max(1, (int) round($attemptCount * 0.27)) : 0;
        $upperIds = $groupSize > 0 ? $attempts->take($groupSize)->pluck('id')->all() : [];
        $lowerIds = $groupSize > 0 ? $attempts->reverse()->take($groupSize)->pluck('id')->all() : [];

        // Kumpulkan seluruh question_id dari semua attempt pada paket ini
        $allQuestionIds = $attempts
            ->flatMap(fn (ExamAttempt $a): array => array_column((array) $a->question_order, 'question_id'))
            ->unique()
            ->values()
            ->all();

        $questions = Question::query()
            ->with('options')
            ->whereIn('id', $allQuestionIds)
            ->orderBy('order_number')
            ->orderBy('id')
            ->get();

        // Indeks jawaban: [question_id][attempt_id] => ExamAttemptAnswer
        $answersIndex = [];
        foreach ($attempts as $attempt) {
            foreach ($attempt->answers as $ans) {
                $answersIndex[$ans->question_id][$attempt->id] = $ans;
            }
        }

        $items = [];
        foreach ($questions as $index => $question) {
            $perAttempt = $answersIndex[$question->id] ?? [];
            $respondents = 0;
            $correctCount = 0;
            $upperCorrect = 0;
            $lowerCorrect = 0;
            $scoreSum = 0.0;

            $optionDistribution = [
                'A' => 0,
                'B' => 0,
                'C' => 0,
                'D' => 0,
                'E' => 0,
                'EMPTY' => 0,
            ];

            foreach ($attempts as $attempt) {
                $inOrder = collect((array) $attempt->question_order)
                    ->contains(fn (array $entry): bool => (int) ($entry['question_id'] ?? 0) === $question->id);

                if (! $inOrder) {
                    continue;
                }

                $respondents++;
                $ans = $perAttempt[$attempt->id] ?? null;
                $payload = is_array($ans?->answer) ? $ans->answer : [];

                if ($question->type === Question::TYPE_PG) {
                    $picked = strtoupper(trim((string) ($payload['selected'] ?? '')));
                    if ($picked !== '' && isset($optionDistribution[$picked])) {
                        $optionDistribution[$picked]++;
                    } else {
                        $optionDistribution['EMPTY']++;
                    }
                } elseif ($question->type === Question::TYPE_PG_KOMPLEKS) {
                    $pickedList = (array) ($payload['selected'] ?? []);
                    if ($pickedList === []) {
                        $optionDistribution['EMPTY']++;
                    } else {
                        foreach ($pickedList as $lbl) {
                            $u = strtoupper(trim((string) $lbl));
                            if (isset($optionDistribution[$u])) {
                                $optionDistribution[$u]++;
                            }
                        }
                    }
                }

                $isFullCredit = false;
                if ($question->type === Question::TYPE_ESAI) {
                    $earned = $ans?->score !== null ? (float) $ans->score : 0.0;
                    $scoreSum += $earned;
                    $isFullCredit = $ans?->score !== null && $earned >= ((float) $question->weight * 0.7);
                } else {
                    $isFullCredit = (bool) ($ans?->is_correct ?? false);
                    $scoreSum += (float) ($ans?->score ?? 0);
                }

                if ($isFullCredit) {
                    $correctCount++;
                    if (in_array($attempt->id, $upperIds, true)) {
                        $upperCorrect++;
                    }
                    if (in_array($attempt->id, $lowerIds, true)) {
                        $lowerCorrect++;
                    }
                }
            }

            $difficulty = $respondents > 0 ? round($correctCount / $respondents, 2) : 0.0;
            $difficultyLabel = match (true) {
                $difficulty >= 0.71 => 'Mudah',
                $difficulty >= 0.31 => 'Sedang',
                default => 'Sukar',
            };

            $discrimination = $groupSize > 0
                ? round(($upperCorrect - $lowerCorrect) / $groupSize, 2)
                : null;

            $discriminationLabel = match (true) {
                $discrimination === null => 'Sampel < 4',
                $discrimination >= 0.30 => 'Baik',
                $discrimination >= 0.20 => 'Cukup',
                default => 'Perlu Revisi',
            };

            $items[] = [
                'number' => $index + 1,
                'question' => $question,
                'snippet' => str(strip_tags((string) $question->content))->squish()->limit(110)->toString(),
                'respondents' => $respondents,
                'correct_count' => $correctCount,
                'avg_item_score' => $respondents > 0 ? round($scoreSum / $respondents, 2) : 0.0,
                'difficulty' => $difficulty,
                'difficulty_label' => $difficultyLabel,
                'discrimination' => $discrimination,
                'discrimination_label' => $discriminationLabel,
                'option_distribution' => $optionDistribution,
            ];
        }

        return [
            'attempt_count' => $attemptCount,
            'average_score' => round((float) $scores->avg(), 2),
            'highest_score' => round((float) $scores->max(), 2),
            'lowest_score' => round((float) $scores->min(), 2),
            'items' => $items,
        ];
    }

    /**
     * Bangun daftar rekap nilai terurut dari koleksi attempt.
     *
     * @param  Collection<int, ExamAttempt>  $attempts
     * @return array<int, array<int, string|int|float>>
     */
    public function buildScoreExportRows(Collection $attempts): array
    {
        $rows = [];
        $no = 1;

        foreach ($attempts as $attempt) {
            $totalQuestions = count((array) ($attempt->question_order ?? []));
            $answeredCount = $attempt->answers->filter(function ($ans): bool {
                $payload = (array) ($ans->answer ?? []);

                return ! empty($payload['selected']) || trim((string) ($payload['text'] ?? '')) !== '';
            })->count();

            $passingScore = (float) ($attempt->package?->passing_score ?? 75);
            $finalScore = $attempt->final_score !== null ? (float) $attempt->final_score : null;

            $kkmStatus = match (true) {
                ! $attempt->isFinished() => 'Belum Selesai',
                $finalScore !== null && $finalScore >= $passingScore => 'Tuntas',
                default => 'Belum Tuntas',
            };

            $rows[] = [
                $no++,
                (string) ($attempt->student?->nis ?? '-'),
                (string) ($attempt->student?->nama ?? $attempt->user?->name ?? '-'),
                (string) ($attempt->student?->kelas_nama ?? '-'),
                (string) ($attempt->student?->room_nama ?? '-'),
                (string) ($attempt->package?->title ?? '-'),
                strtoupper((string) $attempt->status),
                "{$answeredCount}/{$totalQuestions}",
                (float) $attempt->objective_score,
                (float) $attempt->essay_score,
                (float) $attempt->max_score,
                $finalScore ?? 0.0,
                $kkmStatus,
                $attempt->started_at?->format('Y-m-d H:i:s') ?? '-',
                $attempt->submitted_at?->format('Y-m-d H:i:s') ?? '-',
            ];
        }

        return $rows;
    }
}
