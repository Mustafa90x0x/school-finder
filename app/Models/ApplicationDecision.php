<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * إصدار قرار على طلب (M04 S03 T4 / S06). الإصدار الأخير غير المُستبدَل هو
 * القرار النافذ، ويطابق أعمدة applications.decision_*.
 */
class ApplicationDecision extends Model
{
    protected $table = 'application_decisions';

    protected $fillable = [
        'organization_id', 'application_id', 'version', 'decision_type', 'reason',
        'offer_valid_until', 'decided_by', 'decided_at', 'source',
        'guardian_response', 'guardian_responded_at', 'superseded_at',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'offer_valid_until' => 'datetime',
            'decided_at' => 'datetime',
            'guardian_responded_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M04';
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * يُلحق إصداراً جديداً ويختم ما قبله «مُستبدَلاً». مصدر واحد للكتابة
     * يستدعيه المسار القديم (ApplicationService::recordDecision) والجديد.
     */
    public static function appendVersion(Application $application, string $type, ?string $reason, ?int $userId, string $source, $validUntil = null): self
    {
        $now = now();
        $previous = static::where('application_id', $application->id)->whereNull('superseded_at')->pluck('id')->all();
        if ($previous) {
            static::whereIn('id', $previous)->update(['superseded_at' => $now]);
        }

        return static::create([
            'organization_id' => $application->organization_id,
            'application_id' => $application->id,
            'version' => (int) static::where('application_id', $application->id)->max('version') + 1,
            'decision_type' => $type,
            'reason' => $reason,
            'offer_valid_until' => $validUntil,
            'decided_by' => $userId,
            'decided_at' => $now,
            'source' => $source,
        ]);
    }
}
