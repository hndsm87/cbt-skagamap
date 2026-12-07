<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['skagamap_id', 'tahun_akademik', 'semester', 'is_aktif'])]
class TahunAjaran extends Model
{
    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
        ];
    }

    public function examSessions(): HasMany
    {
        return $this->hasMany(ExamSession::class, 'skagamap_tahun_ajaran_id', 'skagamap_id');
    }
}
