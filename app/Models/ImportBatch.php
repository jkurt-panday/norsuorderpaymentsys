<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    protected $fillable = [
        'public_id', 'actor_id', 'type', 'operation', 'status',
        'clean_data_path', 'responses_path', 'selected_references',
        'total', 'processed', 'imported', 'updated', 'skipped', 'duplicates', 'unmatched',
        'result', 'error_message', 'started_at', 'completed_at', 'failure_metadata',
    ];

    protected function casts(): array
    {
        return [
            'selected_references' => 'array',
            'result' => 'array',
            'failure_metadata' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
