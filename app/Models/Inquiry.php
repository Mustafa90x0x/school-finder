<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inquiry extends Model
{
    protected $fillable = [
        'organization_id',
        'opportunity_id',
        'channel',
        'direction',
        'status',
        'content',
        'sent_by',
        'sent_at',
        'parent_id',
        // C-3 (Phase 2) — على الصف الجذر وحده؛ تُكتب من InquiryService.
        'processing_status',
        'assigned_to',
        'topic',
        'processing_started_at',
        'replied_at',
        'closed_at',
        'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'processing_started_at' => 'datetime',
            'replied_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** الاستفسار نفسه: الصف الجذر الوارد. الردود والرسائل اللاحقة أبناؤه. */
    public function scopeThreads(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNull('inquiries.parent_id')->where('inquiries.direction', 'in');
    }

    public function isThread(): bool
    {
        return $this->parent_id === null && $this->direction === 'in';
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** كل رسائل المحادثة بعد الجذر، بالترتيب الزمني. */
    public function messages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderByRaw('coalesce(sent_at, created_at)')->orderBy('id');
    }

    public function getProcessingStatusLabelAttribute(): ?string
    {
        return $this->processing_status ? __('m02.inquiry.processing.'.$this->processing_status) : null;
    }

    /** رمز الموديول في سجل التدقيق (سجل واحد بين M02 و M12). */
    public function moduleCode(): string
    {
        return 'M02';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /** الردود الصادرة على هذا الاستفسار (parent_id). */
    public function replies(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function getChannelLabelAttribute(): string
    {
        return __('messages.leads.channels.' . $this->channel);
    }

    public function getStatusLabelAttribute(): string
    {
        return __('messages.leads.inquiry_statuses.' . $this->status);
    }
}