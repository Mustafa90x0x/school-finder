<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommChannel extends Model
{
    protected $table = 'comms_channels';

    protected $fillable = [
        'organization_id',
        'key',
        'name',
        'is_enabled',
        'is_required',
        'configured_at',
        'adapter',
        'sender',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_required' => 'boolean',
            'configured_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}