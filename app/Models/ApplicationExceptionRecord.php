<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * استثناء على مسار القبول/التسجيل (M04 S03 T4 / S07): انتهاء العرض أو الحجز،
 * الانسحاب، إلغاء التسجيل. سجلّ لا يُعدَّل؛ أثره محفوظ في effect.
 */
class ApplicationExceptionRecord extends Model
{
    public const KINDS = ['offer_expired', 'hold_expired', 'withdrawal', 'enrollment_cancelled'];

    protected $table = 'application_exceptions';

    protected $fillable = [
        'organization_id', 'application_id', 'kind', 'reason', 'effect', 'recorded_by', 'recorded_at',
    ];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    public function moduleCode(): string
    {
        return 'M04';
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
