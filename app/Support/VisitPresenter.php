<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * نصوص العرض النسبية لمواعيد M03: «اليوم 09:30» · «غدًا 10:30» · «بعد غد 10:00» · «أمس 11:00» · «منذ 11 يومًا 12:00».
 */
final class VisitPresenter
{
    public static function when(Carbon $at, ?Carbon $now = null): string
    {
        $now ??= now();
        $days = (int) $now->copy()->startOfDay()->diffInDays($at->copy()->startOfDay(), false);
        $time = $at->format('H:i');

        return match (true) {
            $days === 0 => __('m03.when.today', ['time' => $time]),
            $days === 1 => __('m03.when.tomorrow', ['time' => $time]),
            $days === 2 => __('m03.when.after_tomorrow', ['time' => $time]),
            $days === -1 => __('m03.when.yesterday', ['time' => $time]),
            $days < -1 => trans_choice('m03.when.ago', -$days, ['n' => -$days, 'time' => $time]),
            default => __('m03.when.date', ['date' => $at->translatedFormat('l j F'), 'time' => $time]),
        };
    }

    /** «اليوم» / «القادمة» / «السابقة» — عروض زمنية بالتاريخ (تتقاطع مع الحالات ولا تُجمع معها). */
    public static function timeBucket(Carbon $at, ?Carbon $now = null): string
    {
        $now ??= now();

        return match (true) {
            $at->isSameDay($now) => 'today',
            $at->gt($now->copy()->endOfDay()) => 'upcoming',
            default => 'past',
        };
    }
}
