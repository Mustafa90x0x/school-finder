<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\User;
use App\Services\PermissionScopeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * شاشات التقارير M08 كما في لوحة التصميم (ص 45–52) — مصدر واحد لقائمة الشاشات
 * وأبعاد الترشيح المنطبقة على كل شاشة، ولتحويل مدخلات الترشيح (طلب ويب أو API أو
 * تقرير محفوظ) إلى ReportFilter مقيّد بنطاق فروع المستخدم.
 *
 * قاعدة لا تُكسر: المُرشِّح يضيّق ولا يوسّع — الفرع المطلوب يجب أن يقع داخل نطاق
 * من يفتح التقرير (لا من حفظه).
 */
final class ReportScreen
{
    /** الشاشات التي تُحسب (بلا «التقارير المحفوظة» وهي قائمة إعدادات). */
    public const SCREENS = ['overview', 'funnel', 'sources', 'team', 'visits', 'applications', 'capacity'];

    /** الأبعاد الحقيقية المنطبقة على كل شاشة. ما لا ينطبق يُعرض معطّلاً بسببه. */
    public const DIMENSIONS = [
        'overview' => ['branch', 'campaign', 'year', 'period'],
        'funnel' => ['branch', 'campaign', 'year', 'period'],
        'sources' => ['branch', 'campaign', 'year', 'period'],
        'team' => ['branch', 'campaign', 'year', 'period'],
        // الزيارات بلا سنة دراسية؛ الفترة على موعد الزيارة.
        'visits' => ['branch', 'period'],
        'applications' => ['branch', 'year', 'period'],
        // المقاعد لقطة الآن لا سلسلة زمنية.
        'capacity' => ['branch', 'year'],
    ];

    /** فترات جاهزة (تُحفظ نسبية في التقرير المحفوظ وتُحل عند كل فتح). */
    public const PERIODS = ['all', 'this_month', 'last_30', 'last_90', 'this_year', 'custom'];

    /** المفاتيح المقبولة في المدخلات. */
    public const KEYS = ['branch', 'campaign', 'year', 'period', 'from', 'to'];

    /**
     * فروع المستخدم الفعلية (نطاقه)؛ [] = لا فروع، ولا تُقرأ كـ«كل الفروع».
     *
     * @return array<int, int>
     */
    public static function scopeBranchIds(User $user): array
    {
        $orgId = (int) $user->organization_id;

        return PermissionScopeService::coversAllBranches($user, $orgId)
            ? Branch::where('organization_id', $orgId)->pluck('id')->map('intval')->all()
            : array_values(array_map('intval', PermissionScopeService::branchScope($user, $orgId) ?? []));
    }

    /**
     * يتحقق من مدخلات الترشيح ويعيد المطبَّع منها (للعرض والحفظ).
     * الأبعاد غير المنطبقة على الشاشة تُسقط (الويب يعرضها معطّلة).
     *
     * @param  array<string, mixed>  $input
     * @return array{branch: ?int, campaign: ?int, year: ?int, period: string, from: ?string, to: ?string}
     *
     * @throws ValidationException
     */
    public static function normalize(User $user, string $screen, array $input): array
    {
        $orgId = (int) $user->organization_id;
        $dims = self::DIMENSIONS[$screen] ?? [];
        $input = array_intersect_key($input, array_flip(self::KEYS));
        $input = array_filter($input, fn ($v) => $v !== null && $v !== '');

        $validator = Validator::make($input, [
            'branch' => ['sometimes', 'integer', Rule::in(self::scopeBranchIds($user))],
            'campaign' => ['sometimes', 'integer', Rule::exists('ads_campaigns', 'id')->where('organization_id', $orgId)],
            'year' => ['sometimes', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $orgId)],
            'period' => ['sometimes', 'string', Rule::in(self::PERIODS)],
            'from' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'to' => array_merge(
                ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
                isset($input['from']) ? ['after_or_equal:from'] : [],
            ),
        ], [], [
            'branch' => __('m08.filters.branch'),
            'campaign' => __('m08.filters.campaign'),
            'year' => __('m08.filters.year'),
            'period' => __('m08.filters.period'),
            'from' => __('m08.filters.from'),
            'to' => __('m08.filters.to'),
        ]);

        $data = $validator->validate();

        $period = $data['period'] ?? ((isset($data['from']) || isset($data['to'])) ? 'custom' : 'all');

        $out = [
            'branch' => isset($data['branch']) && in_array('branch', $dims, true) ? (int) $data['branch'] : null,
            'campaign' => isset($data['campaign']) && in_array('campaign', $dims, true) ? (int) $data['campaign'] : null,
            'year' => isset($data['year']) && in_array('year', $dims, true) ? (int) $data['year'] : null,
            'period' => in_array('period', $dims, true) ? $period : 'all',
            'from' => null,
            'to' => null,
        ];

        if ($out['period'] === 'custom') {
            $out['from'] = $data['from'] ?? null;
            $out['to'] = $data['to'] ?? null;
        }

        return $out;
    }

    /**
     * يحل الفترة إلى حدّين فعليين الآن (الفترات النسبية تُحسب عند كل فتح).
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public static function range(array $normalized, ?Carbon $now = null): array
    {
        $now ??= now();

        return match ($normalized['period'] ?? 'all') {
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            'last_30' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            'last_90' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            'custom' => [
                $normalized['from'] ? Carbon::parse($normalized['from'])->startOfDay() : null,
                $normalized['to'] ? Carbon::parse($normalized['to'])->endOfDay() : null,
            ],
            default => [null, null],
        };
    }

    /**
     * ReportFilter مقيّد بنطاق المستخدم من مدخلات مطبَّعة.
     */
    public static function filter(User $user, array $normalized): ReportFilter
    {
        [$from, $to] = self::range($normalized);
        $scope = self::scopeBranchIds($user);

        // الفرع المحفوظ خارج نطاق من يفتح الآن ⇒ لا بيانات (لا توسيع).
        $branchIds = $normalized['branch'] !== null
            ? (in_array($normalized['branch'], $scope, true) ? [$normalized['branch']] : [])
            : $scope;

        return ReportFilter::make(
            (int) $user->organization_id,
            $branchIds,
            $from,
            $to,
            $normalized['year'],
            $normalized['campaign'],
        );
    }

    /**
     * خيارات قوائم الترشيح للمستخدم (فروع نطاقه، أعوام المؤسسة، حملاتها المعروضة).
     *
     * @return array<string, mixed>
     */
    public static function options(User $user): array
    {
        $orgId = (int) $user->organization_id;

        return [
            'branches' => Branch::where('organization_id', $orgId)
                ->whereIn('id', self::scopeBranchIds($user) ?: [0])
                ->orderBy('sort')->orderBy('id')->get(['id', 'name']),
            'years' => AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get(['id', 'name', 'is_current']),
            // المسودة لم تُعرض، فلا نتيجة لتقرير مرشَّح بها.
            'campaigns' => AdsCampaign::where('organization_id', $orgId)->where('status', '!=', 'draft')
                ->orderByDesc('id')->get(['id', 'name', 'status']),
        ];
    }

    /**
     * وصف مقروء للنطاق المحفوظ: «كل الفروع · آخر 30 يومًا».
     */
    public static function describe(User $viewer, array $normalized): string
    {
        $orgId = (int) $viewer->organization_id;
        $parts = [];

        $parts[] = $normalized['branch'] !== null
            ? (Branch::where('organization_id', $orgId)->whereKey($normalized['branch'])->value('name') ?? '#'.$normalized['branch'])
            : __('m08.filters.all_branches');

        if (($normalized['year'] ?? null) !== null) {
            $parts[] = AcademicYear::where('organization_id', $orgId)->whereKey($normalized['year'])->value('name');
        }

        if (($normalized['campaign'] ?? null) !== null) {
            $parts[] = AdsCampaign::where('organization_id', $orgId)->whereKey($normalized['campaign'])->value('name');
        }

        $parts[] = self::periodLabel($normalized);

        return implode(' · ', array_filter($parts));
    }

    public static function periodLabel(array $normalized): string
    {
        $period = $normalized['period'] ?? 'all';

        if ($period !== 'custom') {
            return __('m08.periods.'.$period);
        }

        $from = $normalized['from'] ? Carbon::parse($normalized['from'])->translatedFormat('j M Y') : '…';
        $to = $normalized['to'] ? Carbon::parse($normalized['to'])->translatedFormat('j M Y') : '…';

        return $from.' – '.$to;
    }
}
