<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * معاملة دفع لاشتراك المنصة — M10 S05. الحالة تأتي من المصدر (موفر الدفع أو سداد خارجي
 * مُسجَّل بمرجعه)، لا من انتقال المستخدم لصفحة دفع.
 */
class PaymentTransaction extends Model
{
    public const STATUSES = ['pending', 'confirmed', 'failed', 'refunded'];

    protected $fillable = [
        'organization_id',
        'invoice_id',
        'retry_of_id',
        'refund_of_id',
        'provider',
        'external_id',
        'status',
        'amount',
        'currency',
        'description',
        'failure_reason',
        'recorded_by',
        'occurred_at',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'occurred_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function retryOf()
    {
        return $this->belongsTo(self::class, 'retry_of_id');
    }

    public function retries()
    {
        return $this->hasMany(self::class, 'retry_of_id');
    }

    public function refundOf()
    {
        return $this->belongsTo(self::class, 'refund_of_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
