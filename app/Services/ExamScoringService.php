<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptAnswer;
use App\Models\Question;
use Illuminate\Support\Facades\DB;

class ExamScoringService
{
    public function gradeAndFinalize(ExamAttempt $attempt, bool $timedOut = false): ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $timedOut): ExamAttempt {
            $attempt->refresh();
            if ($attempt->isFinished()) {
                return $attempt;
            }

            $questionOrder = (array) ($attempt->question_order ?? []);
            $questionIds = array_values(array_unique(array_map(
                fn (array $item): int => (int) $item['question_id'],
                $questionOrder
            )));

            $questions = Question::query()
                ->whereIn('id', $questionIds)
                ->get()
                ->keyBy('id');

            $answers = $attempt->answers()->get()->keyBy('question_id');

            $objectiveScore = 0.0;
            $essayScore = 0.0;
            $maxScore = 0.0;

            foreach ($questionOrder as $index => $item) {
                $questionId = (int) $item['question_id'];
                $question = $questions->get($questionId);
                if (! $question) {
                    continue;
                }

                $weight = (float) $question->weight;
                $maxScore += $weight;

                /** @var ExamAttemptAnswer|null $answerRow */
                $answerRow = $answers->get($questionId);
                $answerPayload = is_array($answerRow?->answer) ? $answerRow->answer : [];

                if ($question->type === Question::TYPE_ESAI) {
                    $existingEssayScore = $answerRow?->score !== null ? (float) $answerRow->score : null;
                    if ($existingEssayScore !== null) {
                        $essayScore += $existingEssayScore;
                    }

                    continue;
                }

                $isCorrect = $this->evaluateObjectiveAnswer($question, $answerPayload);
                $earned = $isCorrect ? $weight : 0.0;
                $objectiveScore += $earned;

                if ($answerRow) {
                    $answerRow->update([
                        'is_correct' => $isCorrect,
                        'score' => $earned,
                    ]);
                } else {
                    ExamAttemptAnswer::create([
                        'exam_attempt_id' => $attempt->id,
                        'question_id' => $questionId,
                        'question_number' => $index + 1,
                        'answer' => null,
                        'is_doubtful' => false,
                        'is_correct' => false,
                        'score' => 0.0,
                    ]);
                }
            }

            $finalScore = $maxScore > 0
                ? round((($objectiveScore + $essayScore) / $maxScore) * 100, 2)
                : 0.0;

            $attempt->update([
                'status' => $timedOut ? ExamAttempt::STATUS_TIMED_OUT : ExamAttempt::STATUS_SUBMITTED,
                'submitted_at' => now(),
                'objective_score' => round($objectiveScore, 2),
                'essay_score' => round($essayScore, 2),
                'max_score' => round($maxScore, 2),
                'final_score' => $finalScore,
            ]);

            return $attempt->fresh();
        });
    }

    public function recalculateTotals(ExamAttempt $attempt): ExamAttempt
    {
        return DB::transaction(function () use ($attempt): ExamAttempt {
            $attempt->load(['answers.question']);

            $objectiveScore = 0.0;
            $essayScore = 0.0;
            $maxScore = (float) $attempt->max_score;

            foreach ($attempt->answers as $answerRow) {
                $question = $answerRow->question;
                if (! $question) {
                    continue;
                }

                if ($question->type === Question::TYPE_ESAI) {
                    $essayScore += (float) ($answerRow->score ?? 0);
                } else {
                    $objectiveScore += (float) ($answerRow->score ?? 0);
                }
            }

            $finalScore = $maxScore > 0
                ? round((($objectiveScore + $essayScore) / $maxScore) * 100, 2)
                : 0.0;

            $attempt->update([
                'objective_score' => round($objectiveScore, 2),
                'essay_score' => round($essayScore, 2),
                'final_score' => $finalScore,
            ]);

            return $attempt->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $answerPayload
     */
    protected function evaluateObjectiveAnswer(Question $question, array $answerPayload): bool
    {
        $answerKey = (array) ($question->answer_key ?? []);
        if ($answerKey === []) {
            return false;
        }

        if ($question->type === Question::TYPE_PG) {
            $selected = strtoupper(trim((string) ($answerPayload['selected'] ?? '')));
            $expected = strtoupper(trim((string) ($answerKey[0] ?? '')));

            return $selected !== '' && $selected === $expected;
        }

        if ($question->type === Question::TYPE_PG_KOMPLEKS) {
            $selected = array_map(
                fn (mixed $v): string => strtoupper(trim((string) $v)),
                (array) ($answerPayload['selected'] ?? [])
            );
            $selected = array_values(array_unique(array_filter($selected)));
            sort($selected);

            $expected = array_map(
                fn (mixed $v): string => strtoupper(trim((string) $v)),
                $answerKey
            );
            $expected = array_values(array_unique(array_filter($expected)));
            sort($expected);

            return $selected !== [] && $selected === $expected;
        }

        if ($question->type === Question::TYPE_ISIAN) {
            $studentText = mb_strtolower(trim((string) ($answerPayload['text'] ?? '')));
            if ($studentText === '') {
                return false;
            }

            foreach ($answerKey as $accepted) {
                if (mb_strtolower(trim((string) $accepted)) === $studentText) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }
}
