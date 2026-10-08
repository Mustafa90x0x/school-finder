<?php

namespace App\Support;

/**
 * الشاشة النشطة داخل الموديول أو السجل — تسجّلها <x-tabs> ويقرؤها مسار التنقل في الرأس.
 *
 * تُحفظ على سمات الطلب (لا في حالة ثابتة) حتى لا تتسرب بين طلبين.
 * محتوى الصفحة يُعرض قبل الإطار في Blade، لذا يكون التبويب مسجلاً حين يُبنى الرأس.
 */
class Screen
{
    private const KEY = 'sf.screen';

    public static function set(string $label, ?string $parentUrl = null): void
    {
        request()->attributes->set(self::KEY, ['label' => $label, 'parent_url' => $parentUrl]);
    }

    /** @return array{label: string, parent_url: ?string}|null */
    public static function current(): ?array
    {
        return request()->attributes->get(self::KEY);
    }
}
