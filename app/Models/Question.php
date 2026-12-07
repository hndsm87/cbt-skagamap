<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'question_bank_id',
    'order_number',
    'type',
    'content',
    'image_path',
    'answer_key',
    'weight',
    'explanation',
    'source',
    'created_by',
    'updated_by',
])]
class Question extends Model
{
    public const TYPE_PG = 'pg';

    public const TYPE_PG_KOMPLEKS = 'pg_kompleks';

    public const TYPE_ISIAN = 'isian';

    public const TYPE_ESAI = 'esai';

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_PG => 'Pilihan Ganda',
            self::TYPE_PG_KOMPLEKS => 'PG Kompleks',
            self::TYPE_ISIAN => 'Isian Singkat',
            self::TYPE_ESAI => 'Esai / Uraian',
        ];
    }

    protected function casts(): array
    {
        return [
            'order_number' => 'integer',
            'answer_key' => 'array',
            'weight' => 'decimal:2',
        ];
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'question_bank_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('order_number')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::typeLabels()[$this->type] ?? strtoupper($this->type);
    }
}
