<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب استكمال مستند (M04 S03 T2 / S04). */
class ApplicationCompletionRequest extends Model
{
    protected $table = 'application_completion_requests';

    protected $fillable = [
        'organization_id', 'application_id', 'application_document_id', 'note',
        'requested_by', 'requested_at', 'fulfilled_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'fulfilled_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M04';
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ApplicationDocument::class, 'application_document_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
