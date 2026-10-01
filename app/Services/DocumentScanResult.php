<?php

namespace App\Services;

/**
 * نتيجة فحص ملف واحد.
 *
 * ثلاث حالات لا حالتان، والفارق بينهما تشغيلي لا لفظي:
 *
 *  - `clean`      — فحصته أداة، macromedيم.
 *  - `infected`   — فحصته الأداة ورأت برمجية. الملف يُحذف.
 *  - `unavailable`— **لم يفحصه أحد**. الأداة غائبة أو معطّلة.
 *
 * `unavailable` هو ما لا يجوز ابتلاعه. لو عُومل كـ`clean` لأصبح
 * تعطيل أداة الفحص وسيلةَ تجاوزه: تعطّل clamd = كل الملفات تمرّ.
 * لذلك الحالة الثالثة تُعامَل كـ`fail` لا كـ`pass`: الملف يبقى
 * محبوساً، والرابط مرفوض، ولا يُفتح شيء حتى تعود الأداة.
 */
final class DocumentScanResult
{
    public const CLEAN = 'clean';
    public const INFECTED = 'infected';
    public const UNAVAILABLE = 'unavailable';

    private function __construct(
        public readonly string $verdict,
        public readonly ?string $engine = null,
        public readonly ?string $detail = null,
    ) {}

    public static function clean(string $engine = 'unknown'): self
    {
        return new self(self::CLEAN, $engine);
    }

    public static function infected(string $engine, ?string $detail = null): self
    {
        return new self(self::INFECTED, $engine, $detail);
    }

    /**
     * الأداة لم تستجب. ليست `clean`.
     */
    public static function unavailable(?string $detail = null): self
    {
        return new self(self::UNAVAILABLE, null, $detail);
    }

    /**
     * الملف يبقى محبوساً: لم يُفحص.
     */
    public function isCleared(): bool
    {
        return $this->verdict === self::CLEAN;
    }

    public function isInfected(): bool
    {
        return $this->verdict === self::INFECTED;
    }

    public function isUnavailable(): bool
    {
        return $this->verdict === self::UNAVAILABLE;
    }
}
