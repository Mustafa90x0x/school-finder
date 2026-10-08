<?php

namespace App\Services\Comms;

use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Models\Visit;

/**
 * متغيرات القالب {{…}} — تُملأ من السجل المرتبط فقط (لوحة التصميم ص 77):
 * «الحقل غير المعروف يمنع الإرسال بدل أن يظهر فارغًا».
 *
 * known: متغير له مصدر في السجل. unknown: اسم لا مصدر له (يمنع الإرسال دائمًا).
 * missing: متغير معروف لكن قيمته غائبة في هذا السجل (يمنع الإرسال لهذا السجل).
 */
class TemplateRenderer
{
    /** المتغيرات المدعومة ومصدرها (تُعرض في نموذج القالب). */
    public const KNOWN = [
        'اسم_ولي_الأمر',
        'اسم_الطفل',
        'اسم_الطالب',
        'الصف',
        'الفرع',
        'تاريخ_الزيارة',
        'وقت_الزيارة',
        'اسم_المؤسسة',
    ];

    /** @return array<int, string> */
    public static function variables(?string ...$texts): array
    {
        $found = [];
        foreach ($texts as $text) {
            if ($text === null) {
                continue;
            }
            preg_match_all('/\{\{\s*([^{}]+?)\s*\}\}/u', $text, $m);
            foreach ($m[1] as $name) {
                $found[] = $name;
            }
        }

        return array_values(array_unique($found));
    }

    /** @return array<int, string> */
    public static function unknownVariables(MessageTemplate $template): array
    {
        return array_values(array_diff(self::variables($template->subject, $template->body), self::KNOWN));
    }

    /**
     * @return array{body: string, subject: ?string, missing: array<int,string>, unknown: array<int,string>, sendable: bool}
     */
    public function render(MessageTemplate $template, ?Opportunity $opportunity): array
    {
        $values = $opportunity ? $this->values($opportunity) : [];
        $missing = [];
        $unknown = [];

        $replace = function (?string $text) use ($values, &$missing, &$unknown): ?string {
            if ($text === null) {
                return null;
            }

            return preg_replace_callback('/\{\{\s*([^{}]+?)\s*\}\}/u', function ($m) use ($values, &$missing, &$unknown) {
                $name = $m[1];
                if (! in_array($name, self::KNOWN, true)) {
                    $unknown[] = $name;

                    return '['.$name.']';
                }
                $value = $values[$name] ?? null;
                if (blank($value)) {
                    $missing[] = $name;

                    return '['.$name.']';
                }

                return (string) $value;
            }, $text);
        };

        $body = (string) $replace($template->body);
        $subject = $replace($template->subject);
        $missing = array_values(array_unique($missing));
        $unknown = array_values(array_unique($unknown));

        return [
            'body' => $body,
            'subject' => $subject,
            'missing' => $missing,
            'unknown' => $unknown,
            'sendable' => $missing === [] && $unknown === [],
        ];
    }

    /** @return array<string, ?string> */
    private function values(Opportunity $opportunity): array
    {
        $visit = Visit::where('opportunity_id', $opportunity->id)
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>=', now())
            ->orderBy('scheduled_at')
            ->first();

        $child = trim(($opportunity->first_name ?? '').' '.($opportunity->last_name ?? ''));

        return [
            'اسم_ولي_الأمر' => $opportunity->guardian_name,
            'اسم_الطفل' => $child !== '' ? $child : null,
            'اسم_الطالب' => $child !== '' ? $child : null,
            'الصف' => $opportunity->grade,
            'الفرع' => $opportunity->branch?->name,
            'تاريخ_الزيارة' => $visit?->scheduled_at?->format('Y-m-d'),
            'وقت_الزيارة' => $visit?->scheduled_at?->format('H:i'),
            'اسم_المؤسسة' => $opportunity->organization?->name,
        ];
    }
}
