<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب تصحيح أو حذف بيانات أسرة (M11 S11). */
class DataRequest extends Model
{
    public const TYPES = ['correction', 'deletion'];

    public const STATUSES = ['open', 'approved', 'rejected', 'resolved'];

    protected $fillable = [
        'organization_id', 'branch_id', 'opportunity_id', 'type', 'status', 'reason', 'impact',
        'requested_by', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'impact' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M11';
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
