<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'skagamap_schedule_id',
    'skagamap_exam_session_id',
    'exam_date',
    'start_time',
    'end_time',
    'skagamap_class_id',
    'class_nama',
    'tingkatan',
    'skagamap_mapel_id',
    'mapel_nama',
    'skagamap_room_id',
    'room_nama',
    'cbt_exam_code',
    'link_ujian',
    'observer_user_ids',
])]
class ExamSchedule extends Model
{
    protected function casts(): array
    {
        return [
            'exam_date' => 'date',
            'observer_user_ids' => 'array',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class, 'skagamap_exam_session_id', 'skagamap_id');
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'skagamap_class_id', 'skagamap_id');
    }

    public function mapel(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class, 'skagamap_mapel_id', 'skagamap_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ExamRoom::class, 'skagamap_room_id', 'skagamap_id');
    }

    public function hasObserver(?int $skagamapUserId): bool
    {
        if (! $skagamapUserId) {
            return false;
        }

        $ids = array_map('intval', (array) ($this->observer_user_ids ?? []));

        return in_array($skagamapUserId, $ids, true);
    }
}
