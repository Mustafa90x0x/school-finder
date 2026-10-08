<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Services\PermissionScopeService;
use Illuminate\Support\Collection;

/**
 * سياق الإطار الثابت للوحة (القائمة الجانبية + الرأس) — يُحسب مرة لكل طلب.
 *
 * المرجع (ملف التسليم ص 8): «القائمة الجانبية ثابتة ولا تتغير بالدور ولا بالفرع»،
 * لكن بطاقة المؤسسة أعلاها تعرض نطاق فروع المستخدم، والرأس يحمل مُبدّل العام الدراسي.
 * هذا الصنف يقرأ فقط؛ لا يغير نطاق المستخدم ولا يحفظ اختياراً.
 */
class PanelContext
{
    /** اسم المؤسسة كما يظهر في بطاقة القائمة الجانبية. */
    public static function organizationName(): ?string
    {
        return self::remember('org', fn () => auth()->user()?->organization?->name);
    }

    /**
     * فروع ضمن نطاق المستخدم: null = كل الفروع، وإلا مجموعة الفروع المسندة.
     *
     * @return Collection<int, Branch>|null
     */
    public static function scopedBranches(): ?Collection
    {
        return self::remember('branches', function () {
            $user = auth()->user();

            if ($user === null || $user->organization_id === null) {
                return collect();
            }

            if (PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
                return null;
            }

            $ids = PermissionScopeService::branchScope($user, $user->organization_id) ?? [];

            return Branch::query()
                ->where('organization_id', $user->organization_id)
                ->whereIn('id', $ids)
                ->orderBy('name')
                ->get(['id', 'name']);
        });
    }

    /** نص نطاق الفروع تحت اسم المؤسسة: «كل الفروع» أو اسم الفرع أو «N فروع». */
    public static function branchScopeLabel(): string
    {
        $branches = self::scopedBranches();

        if ($branches === null) {
            return __('messages.shell.all_branches');
        }

        return match ($branches->count()) {
            0 => __('messages.shell.no_branches'),
            1 => (string) $branches->first()->name,
            default => __('messages.shell.n_branches', ['count' => $branches->count()]),
        };
    }

    /** @return Collection<int, AcademicYear> */
    public static function academicYears(): Collection
    {
        return self::remember('years', function () {
            $orgId = auth()->user()?->organization_id;

            if ($orgId === null) {
                return collect();
            }

            return AcademicYear::query()
                ->where('organization_id', $orgId)
                ->orderBy('sort')
                ->orderByDesc('starts_at')
                ->get(['id', 'name', 'code', 'is_current']);
        });
    }

    /**
     * العام المعروض في الرأس: ما في ?year= إن كان عاماً للمؤسسة، وإلا العام الحالي.
     * الشاشات التي تقبل مرشح العام (M02، M04، M05) تقرأ ?year= نفسه؛ فالمُبدّل لا يخترع حالة ثانية.
     */
    public static function selectedYear(): ?AcademicYear
    {
        return self::remember('year', function () {
            $years = self::academicYears();
            $requested = request()->query('year');

            if ($requested !== null && ($match = $years->firstWhere('id', (int) $requested))) {
                return $match;
            }

            return $years->firstWhere('is_current', true) ?? $years->first();
        });
    }

    private static function remember(string $key, callable $resolve): mixed
    {
        // الذاكرة على سمات الطلب نفسه، فلا تتسرب بين طلبين (ولا بين اختبارين).
        $attributes = request()->attributes;
        $attrKey = 'sf.panel.' . (auth()->id() ?? 'guest') . '.' . $key;

        if (! $attributes->has($attrKey)) {
            $attributes->set($attrKey, ['v' => $resolve()]);
        }

        return $attributes->get($attrKey)['v'];
    }
}
