<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptAnswer;
use App\Models\ExamPackage;
use App\Models\Question;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ExamAttemptService
{
    public function __construct(
        protected ExamScoringService $scoringService,
    ) {}

    /**
     * @param  array<string, mixed>  $examContext
     */
    public function findActiveOrFinishedAttempt(ExamPackage $package, User $user): ?ExamAttempt
    {
        return ExamAttempt::query()
            ->where('exam_package_id', $package->id)
            ->where('user_id', $user->id)
            ->where('status', '!=', ExamAttempt::STATUS_RESET)
            ->latest('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $examContext
     */
    public function startOrResume(
        ExamPackage $package,
        User $user,
        ?Student $student,
        array $examContext,
        string $deviceToken,
        ?string $ipAddress,
        ?string $userAgent,
    ): ExamAttempt {
        return DB::transaction(function () use ($package, $user, $student, $examContext, $deviceToken, $ipAddress, $userAgent): ExamAttempt {
            $existing = ExamAttempt::query()
                ->where('exam_package_id', $package->id)
                ->where('user_id', $user->id)
                ->where('status', '!=', ExamAttempt::STATUS_RESET)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if ($existing) {
                if ($existing->isFinished()) {
                    return $existing;
                }

                if ($existing->device_token !== null && $existing->device_token !== '' && ! hash_equals($existing->device_token, $deviceToken)) {
                    throw new RuntimeException('Sesi ujian Anda sedang terkunci di perangkat/browser lain. Hubungi pengawas untuk melakukan reset perangkat.');
                }

                if (now()->greaterThan($existing->ends_at->copy()->addSeconds(15))) {
                    return $this->scoringService->gradeAndFinalize($existing, true);
                }

                $existing->update([
                    'device_token' => $existing->device_token ?: $deviceToken,
                    'ip_address' => $ipAddress,
                    'last_activity_at' => now(),
                ]);

                return $existing;
            }

            $questionOrder = $this->generateQuestionOrder($package);
            if ($questionOrder === []) {
                throw new RuntimeException('Paket ujian ini belum memiliki butir soal.');
            }

            $questionIds = array_column($questionOrder, 'question_id');
            $maxScore = (float) Question::query()->whereIn('id', $questionIds)->sum('weight');

            $startedAt = now();
            $endsAt = $startedAt->copy()->addMinutes($package->duration_minutes);

            return ExamAttempt::create([
                'exam_package_id' => $package->id,
                'student_id' => $student?->id,
                'user_id' => $user->id,
                'skagamap_schedule_id' => isset($examContext['schedule_id']) ? (int) $examContext['schedule_id'] : null,
                'skagamap_exam_session_id' => isset($examContext['exam_session_id']) ? (int) $examContext['exam_session_id'] : null,
                'status' => ExamAttempt::STATUS_IN_PROGRESS,
                'started_at' => $startedAt,
                'ends_at' => $endsAt,
                'device_token' => $deviceToken,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'question_order' => $questionOrder,
                'max_score' => round($maxScore, 2),
                'last_activity_at' => $startedAt,
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function buildClientPayload(ExamAttempt $attempt): array
    {
        $questionOrder = (array) ($attempt->question_order ?? []);
        $questionIds = array_map(fn (array $item): int => (int) $item['question_id'], $questionOrder);

        $questions = Question::query()
            ->with('options')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');

        $savedAnswers = $attempt->answers()->get()->keyBy('question_id');

        $serializedQuestions = [];
        $displayLetters = ['A', 'B', 'C', 'D', 'E'];

        foreach ($questionOrder as $idx => $entry) {
            $questionId = (int) $entry['question_id'];
            $question = $questions->get($questionId);
            if (! $question) {
                continue;
            }

            $optionOrder = (array) ($entry['option_order'] ?? []);
            $optionsByLabel = $question->options->keyBy('label');
            $serializedOptions = [];

            foreach ($optionOrder as $optIdx => $originalLabel) {
                $opt = $optionsByLabel->get($originalLabel);
                if (! $opt) {
                    continue;
                }

                $serializedOptions[] = [
                    'key' => $opt->label,
                    'display_label' => $displayLetters[$optIdx] ?? $opt->label,
                    'content' => $opt->content,
                    'image_url' => $opt->image_path ? Storage::disk('public')->url($opt->image_path) : null,
                ];
            }

            $saved = $savedAnswers->get($questionId);

            $serializedQuestions[] = [
                'id' => $question->id,
                'number' => $idx + 1,
                'type' => $question->type,
                'content' => $question->content,
                'image_url' => $question->image_path ? Storage::disk('public')->url($question->image_path) : null,
                'options' => $serializedOptions,
                'saved_answer' => $saved?->answer,
                'is_doubtful' => (bool) ($saved?->is_doubtful ?? false),
            ];
        }

        return [
            'attempt_id' => $attempt->id,
            'remaining_seconds' => $attempt->remainingSeconds(),
            'server_timestamp' => now()->timestamp,
            'questions' => $serializedQuestions,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $answerData
     */
    public function saveSingleAnswer(
        ExamAttempt $attempt,
        int $questionId,
        ?array $answerData,
        bool $isDoubtful,
    ): ExamAttemptAnswer {
        $questionNumber = $this->resolveQuestionNumber($attempt, $questionId);

        $record = ExamAttemptAnswer::updateOrCreate(
            [
                'exam_attempt_id' => $attempt->id,
                'question_id' => $questionId,
            ],
            [
                'question_number' => $questionNumber,
                'answer' => $answerData,
                'is_doubtful' => $isDoubtful,
                'answered_at' => now(),
            ]
        );

        $attempt->update(['last_activity_at' => now()]);

        return $record;
    }

    /**
     * @param  array<int, array{question_id: int, answer: array<string, mixed>|null, is_doubtful: bool}>  $items
     */
    public function saveBatchAnswers(ExamAttempt $attempt, array $items): int
    {
        return DB::transaction(function () use ($attempt, $items): int {
            $saved = 0;

            foreach ($items as $item) {
                $questionId = (int) ($item['question_id'] ?? 0);
                if ($questionId <= 0) {
                    continue;
                }

                $number = $this->findQuestionNumber($attempt, $questionId);
                if ($number === null) {
                    continue;
                }

                ExamAttemptAnswer::updateOrCreate(
                    [
                        'exam_attempt_id' => $attempt->id,
                        'question_id' => $questionId,
                    ],
                    [
                        'question_number' => $number,
                        'answer' => is_array($item['answer'] ?? null) ? $item['answer'] : null,
                        'is_doubtful' => (bool) ($item['is_doubtful'] ?? false),
                        'answered_at' => now(),
                    ]
                );

                $saved++;
            }

            $attempt->update(['last_activity_at' => now()]);

            return $saved;
        });
    }

    /**
     * @return array<int, array{question_id: int, option_order: array<int, string>}>
     */
    protected function generateQuestionOrder(ExamPackage $package): array
    {
        $banks = $package->questionBanks()
            ->with(['questions' => fn ($q) => $q->with('options')->orderBy('order_number')->orderBy('id')])
            ->get();

        $selectedQuestions = collect();

        foreach ($banks as $bank) {
            $bankQuestions = $bank->questions;
            if ($package->shuffle_questions) {
                $bankQuestions = $bankQuestions->shuffle();
            }

            $limit = $bank->pivot->question_count;
            if ($limit !== null && (int) $limit > 0) {
                $bankQuestions = $bankQuestions->take((int) $limit);
            }

            $selectedQuestions = $selectedQuestions->concat($bankQuestions);
        }

        if ($package->shuffle_questions) {
            $selectedQuestions = $selectedQuestions->shuffle();
        }

        if ($package->max_questions !== null && (int) $package->max_questions > 0) {
            $selectedQuestions = $selectedQuestions->take((int) $package->max_questions);
        }

        return $selectedQuestions->values()->map(function (Question $question) use ($package): array {
            $labels = $question->options->pluck('label')->values()->all();
            if ($package->shuffle_options && count($labels) > 1) {
                shuffle($labels);
            }

            return [
                'question_id' => $question->id,
                'option_order' => $labels,
            ];
        })->all();
    }

    protected function resolveQuestionNumber(ExamAttempt $attempt, int $questionId): int
    {
        $number = $this->findQuestionNumber($attempt, $questionId);
        if ($number === null) {
            throw new RuntimeException('Soal tidak termasuk dalam paket ujian ini.');
        }

        return $number;
    }

    protected function findQuestionNumber(ExamAttempt $attempt, int $questionId): ?int
    {
        foreach ((array) ($attempt->question_order ?? []) as $idx => $entry) {
            if ((int) ($entry['question_id'] ?? 0) === $questionId) {
                return $idx + 1;
            }
        }

        return null;
    }
}
