<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'skagamap_student_id',
    'skagamap_user_id',
    'nis',
    'nama',
    'skagamap_kelas_id',
    'kelas_nama',
    'tingkatan',
    'skagamap_jurusan_id',
    'skagamap_room_id',
    'room_nama',
    'status',
])]
class Student extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'skagamap_kelas_id', 'skagamap_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ExamRoom::class, 'skagamap_room_id', 'skagamap_id');
    }
}
