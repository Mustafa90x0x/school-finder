<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $fillable = [
        'organization_id',
        'subscription_id',
        'number',
        'status',
        'amount',
        'currency',
        'description',
        'issued_at',
        'due_at',
        'paid_at',
        'period_start',
        'period_end',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    /** معاملات الدفع المرتبطة (M10 S05). */
    public function transactions()
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /** بنود الحملات المرتبطة بهذه الفاتورة (ads_campaigns.invoice_id). */
    public function campaigns()
    {
        return $this->hasMany(AdsCampaign::class);
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}