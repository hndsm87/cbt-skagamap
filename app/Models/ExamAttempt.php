<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'exam_package_id',
    'student_id',
    'user_id',
    'skagamap_schedule_id',
    'skagamap_exam_session_id',
    'status',
    'started_at',
    'ends_at',
    'submitted_at',
    'device_token',
    'ip_address',
    'user_agent',
    'question_order',
    'objective_score',
    'essay_score',
    'max_score',
    'final_score',
    'last_activity_at',
])]
class ExamAttempt extends Model
{
    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_TIMED_OUT = 'timed_out';

    public const STATUS_RESET = 'reset';

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'submitted_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'question_order' => 'array',
            'objective_score' => 'decimal:2',
            'essay_score' => 'decimal:2',
            'max_score' => 'decimal:2',
            'final_score' => 'decimal:2',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(ExamPackage::class, 'exam_package_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ExamAttemptAnswer::class)->orderBy('question_number');
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_TIMED_OUT], true);
    }

    public function remainingSeconds(): int
    {
        if ($this->isFinished()) {
            return 0;
        }

        return max(0, $this->ends_at->timestamp - now()->timestamp);
    }
}
