<?php

namespace App\Http\Resources;

use App\Models\Organization;
use App\Services\SettingService;

/**
 * مجموعة إعدادات المؤسسة (M11).
 *
 * ليس مورد JsonResource لأن المُدخل هو (مؤسسة + مفتاح مجموعة) وليس
 * سجلاً مربوطاً. كل قيمة تُعاد مع قيمتها الافتراضية فيعرف العميل
 * ما تغيّر وما هو على أصله بدل مقارنة نصية.
 */
final class SettingGroup
{
    /** @return array<string, mixed> */
    public static function toArray(Organization $organization, string $group): array
    {
        $service = new SettingService;

        $values = $service->group($organization, $group);
        $fields = [];

        foreach ($values as $key => $value) {
            $default = $service->default($key);

            $fields[] = [
                'key' => $key,
                'value' => $value,
                'default' => $default,
                'is_changed' => $value !== $default,
            ];
        }

        return [
            'group' => $group,
            'fields' => $fields,
            'changed_count' => count(array_filter($fields, fn (array $f) => $f['is_changed'])),
        ];
    }
}
