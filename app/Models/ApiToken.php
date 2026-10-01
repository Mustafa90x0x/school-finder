<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * رمز واجهة برمجية (first-party). يخزّن البصمة فقط، لا الرمز الأصلي.
 */
class ApiToken extends Model
{
    /** @use HasFactory<\Database\Factories\ApiTokenFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'token_hash',
        'uuid',
        'session_uuid',
        'name',
        'device_name',
        'ip_address',
        'user_agent',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** رمز فعّال: غير ملغى، لم تنتهِ صلاحيته، ومستخدمه ما زال نشطاً. */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** هل انتهت صلاحية التمديد (الجلسة)؟ */
    public function sessionIsExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isRefresh(): bool
    {
        return $this->name === 'refresh';
    }

    /**
     * تحديث الطابع الزمني للاستخدام، بكتابة واحدة كل دقيقة على الأكثر.
     *
     * بلا هذا التخفيف يُكتب السجل في كل طلب، وهو write ثمرة مكلفة
     * على جدول ينمو مع عدد الطلبات لا مع عدد الجلسات.
     */
    public function markUsed(): void
    {
        $now = Carbon::now();

        if ($this->last_used_at !== null && $this->last_used_at->diffInSeconds($now) < 60) {
            return;
        }

        $this->forceFill(['last_used_at' => $now])->save();
    }

    public function revoke(?string $reason = null): void
    {
        if ($this->revoked_at !== null) {
            return;
        }

        $this->forceFill([
            'revoked_at' => now(),
            'revoked_reason' => $reason,
        ])->save();
    }
}
