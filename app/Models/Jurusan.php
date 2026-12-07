<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['skagamap_id', 'nama_jurusan', 'singkatan'])]
class Jurusan extends Model
{
    public function kelas(): HasMany
    {
        return $this->hasMany(Kelas::class, 'skagamap_jurusan_id', 'skagamap_id');
    }
}
