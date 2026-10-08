<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** تاريخ عربي للعرض في شاشات M05: «12 سبتمبر 2026». */
class M05Date
{
    public static function format($date, bool $withTime = false): string
    {
        if ($date === null) {
            return '—';
        }

        $d = Carbon::parse($date);
        $months = __('m05.months');
        $month = is_array($months) ? ($months[$d->month - 1] ?? $d->month) : $d->month;

        return $d->day.' '.$month.' '.$d->year.($withTime ? ' '.$d->format('H:i') : '');
    }
}
