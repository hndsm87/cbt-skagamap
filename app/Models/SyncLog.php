<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['scope', 'status', 'summary', 'error_message', 'triggered_by', 'synced_at'])]
class SyncLog extends Model
{
    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
