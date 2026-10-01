<?php

namespace App\Support;

/**
 * كتالوج الموديولات الاثني عشر — مصدره config/schoolfinder.php.
 * الأكواد M01..M12 ثابتة ومطلوبة من المرجع ولا يجوز تغييرها.
 */
class ModuleCatalog
{
    public static function all(): array
    {
        return config('schoolfinder.modules', []);
    }

    public static function find(string $code): ?array
    {
        return config("schoolfinder.modules.{$code}");
    }

    public static function keyToCode(string $key): ?string
    {
        foreach (self::all() as $code => $module) {
            if ($module['key'] === $key) {
                return $code;
            }
        }

        return null;
    }

    public static function groups(): array
    {
        return config('schoolfinder.module_groups', []);
    }

    public static function modulesByGroup(string $group): array
    {
        return array_filter(
            self::all(),
            fn ($module) => $module['group'] === $group,
        );
    }

    public static function name(string $code): ?string
    {
        return self::find($code)['name'] ?? null;
    }
}