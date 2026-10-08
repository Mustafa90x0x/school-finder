<?php

namespace App\Models;

use App\Services\CommsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryLog extends Model
{
    protected $table = 'delivery_logs';

    protected $fillable = [
        'organization_id',
        'template_id',
        'opportunity_id',
        'application_id',
        'channel',
        'recipient',
        'direction',
        'status',
        'sent_at',
        'delivered_at',
        'read_at',
        'error',
        // M12 «سجل التسليم» (0120): المنفّذ وطريق الإرسال وسبب الفشل وعدد المحاولات.
        'sent_by',
        'transport',
        'failure_reason',
        'attempts',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /** رمز الموديول في سجل التدقيق. */
    public function moduleCode(): string
    {
        return 'M12';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** المنفّذ: العضو الذي أرسل الرسالة أو سجّل إرسالها. */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return CommsService::deliveryStatusLabel($this->status);
    }

    public function getStatusColorAttribute(): string
    {
        return CommsService::deliveryStatusColor($this->status);
    }

    public function getChannelLabelAttribute(): string
    {
        return CommsService::channelLabel($this->channel);
    }
}