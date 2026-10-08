<?php

namespace App\Support\M01M02;

use Illuminate\Support\Carbon;

/** فترات الترشيح المسمّاة لشاشات M02 (تاريخ الدخول · تاريخ الورود · فترة النشاط). */
final class Periods
{
    /** المفتاح ⇐ عدد الأيام (0 = اليوم). */
    public const PERIODS = ['today' => 0, '7d' => 7, '30d' => 30, '90d' => 90];

    public static function since(?string $key): ?Carbon
    {
        if ($key === null || ! array_key_exists($key, self::PERIODS)) {
            return null;
        }

        return self::PERIODS[$key] === 0 ? now()->startOfDay() : now()->subDays(self::PERIODS[$key])->startOfDay();
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(array_keys(self::PERIODS))->mapWithKeys(fn ($k) => [$k => __('m01m02.periods.'.$k)])->all();
    }
}
