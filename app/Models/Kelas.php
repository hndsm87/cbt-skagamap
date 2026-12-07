<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['skagamap_id', 'tingkatan', 'nama', 'skagamap_jurusan_id'])]
class Kelas extends Model
{
    protected $table = 'kelas';

    public function jurusan(): BelongsTo
    {
        return $this->belongsTo(Jurusan::class, 'skagamap_jurusan_id', 'skagamap_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'skagamap_kelas_id', 'skagamap_id');
    }
}
