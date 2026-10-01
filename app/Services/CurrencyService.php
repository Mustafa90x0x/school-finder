<?php

namespace App\Services;

/**
 * خدمة العملات — رمز/اسم/رمز العملة الواحدة لكل اللوحة (الخطة، الفواتير، وسائل الدفع، أدلة الرسوم، الإعدادات).
 * قائمة الرموز مصدرها config('schoolfinder.currencies') (يتضمن الجنيه المصري EGP — القيم داخل أقواس [ ] في المرجع).
 */
class CurrencyService
{
    /** رموز العملات المعتمدة. */
    public static function codes(): array
    {
        return array_values(config('schoolfinder.currencies', []));
    }

    /** خريطة الرمز → الاسم المترجم. */
    public static function name(string $code): string
    {
        $translated = __('messages.currencies.'.$code);

        return $translated !== 'messages.currencies.'.$code && $translated !== $code ? $translated : $code;
    }

    /** رمز العملة المحلي (مثال: EGP → ج.م، SAR → ر.س). */
    public static function symbol(string $code): string
    {
        $symbols = [
            'SAR' => 'ر.س',
            'EGP' => 'ج.م',
            'AED' => 'د.إ',
            'KWD' => 'د.ك',
            'QAR' => 'ر.ق',
            'BHD' => 'د.ب',
            'OMR' => 'ر.ع',
            'JOD' => 'د.أ',
        ];

        return $symbols[$code] ?? $code;
    }

    /** هل الرمز ضمن المعتمد؟ */
    public static function valid(string $code): bool
    {
        return in_array($code, self::codes(), true);
    }
}