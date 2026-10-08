<?php

namespace App\Support;

/**
 * «آخر ما نُفِّذ في هذه الجلسة» (M03 S02/S04): سطران فقط؛ والسجل الكامل في سجل التدقيق لا في الشاشة.
 */
final class VisitSessionLog
{
    private const KEY = 'm03_log';

    public static function push(string $line): void
    {
        $log = array_slice(array_merge([$line], (array) session(self::KEY, [])), 0, 2);
        session([self::KEY => $log]);
    }

    /** @return array<int, string> */
    public static function lines(): array
    {
        return array_values(array_filter((array) session(self::KEY, []), 'is_string'));
    }
}
