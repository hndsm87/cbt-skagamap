<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'exam_attempt_id',
    'question_id',
    'question_number',
    'answer',
    'is_doubtful',
    'is_correct',
    'score',
    'answered_at',
])]
class ExamAttemptAnswer extends Model
{
    protected function casts(): array
    {
        return [
            'question_number' => 'integer',
            'answer' => 'array',
            'is_doubtful' => 'boolean',
            'is_correct' => 'boolean',
            'score' => 'decimal:2',
            'answered_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
