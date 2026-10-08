<?php

namespace App\Support\M09M10;

use App\Services\CurrencyService;
use Illuminate\Support\Number;

/**
 * عرض موحّد لمبالغ ووحدات شاشات الاشتراك والفوترة (M10): المبلغ برمز العملة المحلي (CurrencyService::symbol —
 * «ج.م» كباقي اللوحة) لا برمز ISO، وسعة التخزين بوحدة عربية («10 جيجابايت»).
 */
class Display
{
    /** «1,499 ج.م» — بلا كسور حين يكون المبلغ صحيحًا ما لم تُطلب منازل. */
    public static function money(mixed $amount, ?string $currency, ?int $decimals = null): string
    {
        $v = (float) $amount;
        $decimals ??= floor($v) == $v ? 0 : 2;

        return Number::format($v, $decimals).' '.CurrencyService::symbol((string) ($currency ?: 'EGP'));
    }

    /** «10 GB» / «1024» (ميجابايت) → «10 جيجابايت». قيمة غير مفهومة تُعرض كما هي. */
    public static function storage(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return Number::format((float) $value).' '.__('fx-admin.units.MB');
        }

        if (preg_match('/^\s*([\d.,]+)\s*([KMGT]B)\s*$/i', (string) $value, $m)) {
            return $m[1].' '.__('fx-admin.units.'.strtoupper($m[2]));
        }

        return (string) $value;
    }
}
