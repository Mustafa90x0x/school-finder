<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * M09 S01 — «آخر نشاط»: يُختم وقت آخر دخول ناجح عند حدث Login (اكتشاف أحداث Laravel الافتراضي).
 * لا جلسات تُتتبَّع ولا نشاط يُخمَّن؛ ما يظهر هو آخر دخول مسجَّل أو آخر إجراء في سجل التدقيق.
 * updateQuietly: الختم ليس تعديلاً على العضو، فلا يحرّك updated_at ولا أحداث النموذج.
 */
class RecordLastLogin
{
    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
        }
    }
}
