<?php

namespace App\Http\Resources;

/**
 * أشكال المراجع الصغيرة المضمّنة داخل موارد أخرى.
 *
 * (فرع، سنة دراسية، مستخدم مختصر) تُستهلك في عشرات الموارد؛
 * تجميعها هنا يمنع تكرار ثلاثة أصناف في ثلاثين ملفاً.
 *
 * كل دالة ترجع مصفوفة جاهزة — ليست JsonResource لأنها دائماً
 * مضمّنة (nested) لا العنصر الجذر للاستجابة.
 */
use Illuminate\Http\Request;
use Illuminate\Http\Resources\MissingValue;

final class Refs
{
    /**
     * تحويل ناتج whenLoaded() إلى قيمة آمنة.
     *
     * whenLoaded() يعيد MissingValue لا null عند عدم التحميل، وهي
     * كائن صالح للتمرير إلى ?object، فأي وصول لخصائصه ينفجر. كل
     * الدالات هنا تمرّ من هذا الحاجب، فيكفي أن يمرّر المورد الناتج
     * كما هو دون تصريف.
     */
    private static function guard(mixed $value): ?object
    {
        if ($value === null || $value instanceof MissingValue) {
            return null;
        }

        return is_object($value) ? $value : null;
    }

    /** فرع (مختصر). */
    public static function branch(?object $branch): ?array
    {
        $branch = self::guard($branch);

        if ($branch === null) {
            return null;
        }

        return [
            'id' => (int) $branch->id,
            'name' => $branch->name,
            'code' => $branch->code ?? null,
            'is_active' => (bool) ($branch->is_active ?? true),
        ];
    }

    /** سنة دراسية. */
    public static function academicYear(?object $year): ?array
    {
        $year = self::guard($year);

        if ($year === null) {
            return null;
        }

        return [
            'id' => (int) $year->id,
            'name' => $year->name,
            'starts_at' => $year->starts_at?->toDateString(),
            'ends_at' => $year->ends_at?->toDateString(),
            'is_current' => (bool) ($year->is_current ?? false),
        ];
    }

    /**
     * مستخدم مختصر (المُسند، المسؤول عن الزيارة…).
     *
     * لا يُعاد أي شيء حسّاس: لا بريد، ولا تجزئة، ولا نطاق فروع.
     */
    public static function user(?object $user): ?array
    {
        $user = self::guard($user);

        if ($user === null) {
            return null;
        }

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'is_active' => (bool) ($user->is_active ?? true),
        ];
    }

    /** قائمة مراجع. */
    public static function users(iterable $users): array
    {
        $out = [];

        foreach ($users as $user) {
            $ref = self::user($user);

            if ($ref !== null) {
                $out[] = $ref;
            }
        }

        return $out;
    }

    /** فروع وسنوات معاً — لتعبئة قوائم الاختيار. */
    public static function scope(iterable $branches, iterable $years): array
    {
        return [
            'branches' => array_values(array_filter(array_map([self::class, 'branch'], iterator_to_array($branches)))),
            'academic_years' => array_values(array_filter(array_map([self::class, 'academicYear'], iterator_to_array($years)))),
        ];
    }

    /**
     * عملة المؤسسة الحالية.
     *
     * مصدرها إعداد المؤسسة (organization_settings) لا عمود على organizations،
     * لذلك تُقرأ مرة واحدة لكل طلب وتُخزَّن على الطلب نفسه.
     */
    public static function organizationCurrency(Request $request): string
    {
        if ($request->attributes->has('sf_org_currency')) {
            return (string) $request->attributes->get('sf_org_currency');
        }

        $currency = 'EGP';
        $organization = $request->user()?->organization;

        if ($organization !== null) {
            $currency = (string) (new \App\Services\SettingService)->get($organization, 'currency');
        }

        $request->attributes->set('sf_org_currency', $currency);

        return $currency;
    }
}
