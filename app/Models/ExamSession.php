<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['skagamap_id', 'nama_ujian', 'skagamap_tahun_ajaran_id', 'is_aktif'])]
class ExamSession extends Model
{
    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
        ];
    }

    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'skagamap_tahun_ajaran_id', 'skagamap_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ExamSchedule::class, 'skagamap_exam_session_id', 'skagamap_id');
    }
}
