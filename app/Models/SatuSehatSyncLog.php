<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SatuSehatSyncLog extends Model
{
    use BelongsToClinic;

    protected $table = 'satusehat_sync_logs';

    protected $fillable = [
        'klinik_id',
        'resource_type',
        'local_type',
        'local_id',
        'dedupe_key',
        'satusehat_id',
        'status',
        'attempts',
        'payload',
        'response',
        'error_message',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'response' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function local(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'local_type', 'local_id');
    }
}
