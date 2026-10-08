<?php

namespace App\Support;

/**
 * عدد + معدود بالمطابقة العربية الصحيحة (شاشات M04/M05):
 * 1 → «يوم واحد» · 2 → «يومان» · 3–10 → «5 أيام» · 11–99 → «30 يومًا» · 0/100… → «100 يوم».
 * الصيغ في lang/<locale>/m05.php تحت `count_words.<noun>` بالترتيب: one|two|few|many|other.
 */
class ArabicCount
{
    public static function days(int $n): string
    {
        return self::format($n, 'days');
    }

    public static function times(int $n): string
    {
        return self::format($n, 'times');
    }

    public static function format(int $n, string $noun): string
    {
        $forms = __('m05.count_words.'.$noun);
        if (! is_array($forms)) {
            return (string) $n;
        }

        $mod = abs($n) % 100;
        $form = match (true) {
            $n === 1 => 'one',
            $n === 2 => 'two',
            $mod >= 3 && $mod <= 10 => 'few',
            $mod >= 11 && $mod <= 99 => 'many',
            default => 'other',
        };

        return str_replace(':count', (string) $n, $forms[$form] ?? (string) $n);
    }
}
