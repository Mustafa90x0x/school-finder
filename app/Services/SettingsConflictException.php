<?php

namespace App\Services;

use RuntimeException;

/** تعارض تحرير متزامن على إعدادات (عُدّلت بعد فتح الشاشة) — لا يُكتب فوقها تلقائياً. */
class SettingsConflictException extends RuntimeException
{
    /** @param  array<string, array{theirs:mixed, mine:mixed}>  $conflicts */
    public function __construct(public readonly array $conflicts)
    {
        parent::__construct('SETTINGS_CONFLICT');
    }
}
