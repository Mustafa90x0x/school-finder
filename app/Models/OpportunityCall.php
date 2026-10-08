<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مكالمة مسجَّلة على الفرصة — نشاط في الرحلة، لا مرحلة ولا مصدر اكتساب (لوحة التصميم ص 7–8). */
class OpportunityCall extends Model
{
    public const DIRECTIONS = ['out', 'in'];

    protected $fillable = [
        'organization_id', 'opportunity_id', 'direction', 'connected', 'duration_minutes', 'summary', 'called_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'connected' => 'boolean',
            'duration_minutes' => 'integer',
            'called_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M02';
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** «مكالمة صادرة · تم الرد» */
    public function getHeadlineAttribute(): string
    {
        return __('m01m02.calls.headline', [
            'direction' => __('m01m02.calls.direction.'.$this->direction),
            'result' => __($this->connected ? 'm01m02.calls.connected' : 'm01m02.calls.not_connected'),
        ]);
    }
}
