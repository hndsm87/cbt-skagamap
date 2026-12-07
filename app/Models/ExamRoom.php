<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['skagamap_id', 'nama_ruang', 'kapasitas'])]
class ExamRoom extends Model
{
    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
        ];
    }
}
