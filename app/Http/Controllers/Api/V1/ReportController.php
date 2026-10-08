<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\Refs;
use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Services\ReportService;
use App\Support\ReportFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * التقارير والتحليلات — M08.
 *
 * الموديول كله قراءة: لا مسار كتابة واحداً، فمفتاح واحد
 * m08.screen يكفي ولا وجود لـ m08.record على هذه المسارات.
 *
 * ملاحظتان:
 *
 * 1) التبويب المجهول 422 لا ارتداد صامت إلى overview. الويب
 *    يُسقط أي قيمة غير معروفة على overview، فعميل الـ API الذي
 *    يخطئ في الاسم يحصل على تقرير صحيح لتبويب آخر — خطأ صامت
 *    بغلاف 200. الصمت في الـ API ممنوع: العميل يعرض «نظرة
 *    عامة» بينما ظنّ أنه طلب «القبول».
 *
 * 2) has_data مع كل استجابة. الويب يحسبها في المتحكم لعرض
 *    حالة فراغ؛ والنتيجة نفسها نافعة للعميل فلا تُحسب مرتين
 *    ولا يُترك له أن يخمّن: هل الصفر يعني «لا بيانات» أم
 *    «مؤشّر خطأ».
 */
class ReportController extends ApiController
{
    public function __construct(private ReportService $reports) {}

    public function index(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M08', 'screen');

        $tab = $this->tab($request);
        $orgId = $this->organizationId($request);

        // نطاق الفروع: كل موديول آخر يمرّ على scopedQuery، والتقارير
        // كانت الاستثناء الوحيد — فمستخدم نطاقه فرع واحد كان يقرأ
        // تجميعات المؤسسة كاملة. المُرشِّح يضيق ولا يوسّع أبداً،
        // فـ branch معامل تضييق داخل النطاق لا مخرجٌ منه.
        $filter = $this->filter($request, $tab, $orgId);

        $data = match ($tab) {
            'funnel' => $this->reports->funnel($filter),
            'sources' => $this->reports->sources($filter),
            'opportunities' => $this->reports->opportunities($filter),
            'applications' => $this->reports->applications($filter),
            'visits' => $this->reports->visits($filter),
            'capacity' => $this->reports->capacity($filter),
            'campaigns' => $this->reports->campaigns($filter),
            'overview' => $this->reports->overview($filter),
        };

        return ApiEnvelope::item($data, [
            'tab' => $tab,
            'tabs' => ReportService::tabs(),
            'has_data' => $this->hasData($tab, $data),
            'branch_scope' => $this->coversAllBranches($request) ? 'all' : $filter->branchIds,
            'parameters' => $filter->describe(),
            'accepted_parameters' => self::DIMENSIONS[$tab],
        ]);
    }

    public function tabs(): JsonResponse
    {
        return ApiEnvelope::item([
            'tabs' => ReportService::tabs(),
        ]);
    }

    /**
     * GET /reports/filters — قوائم الاختيار وأبعاد كل تبويب.
     *
     * `index` يردّ `accepted_parameters` في `meta` لكل استجابة،
     * وهو يفي التوثيق ويقشل بناء ورقة تصفية: الورقة تُفتح قبل
     * أول طلب، فما من استجابة بعد لئن تقرأ منها. والفروع
     * والسنوات والحملات لا يقرأها أي مسار تقرير آخر.
     *
     * الأبعاد تُنسخ من `DIMENSIONS` لا تُكتب ثانية: مصدر واحد
     * لقائمة الأبعاد، وإلا بنى العميل ورقة تصفية لا يوافقها
     * الخادم فيردّ عليه `filter_not_applicable` على معامل
     * عرضته له الورقة نفسها.
     */
    public function filters(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M08', 'screen');

        $orgId = $this->organizationId($request);
        $branchIds = $this->scopedBranchIds($request);

        // الأبعاد مجمّعة على كل التبويبات: ورقة التصفية واحدة
        // تتبدّل تبويباتها، فترسل union لا بُعد تبويب بعينه.
        $dimensions = [];

        foreach (ReportService::tabs() as $tab) {
            $dimensions[$tab] = self::DIMENSIONS[$tab];
        }

        return ApiEnvelope::item([
            'tabs' => ReportService::tabs(),
            'dimensions' => $dimensions,

            /*
             * محسوب من كل الأبعاد لا مأخوذ من تبويب بعينه.
             *
             * `overview` يساوي الاتحاد اليوم بالمصادفة: هو أول
             * صف في الثابت وهو الأوسع. أول بُعد يُضاف لتبويب
             * واحد — `stage` مثلاً — يجعل هذه السطر ينقصه، فيبني
             * العميل ورقة تصفية لا فيها بُعد موجود ويظنّ أنه في
             * كل التبويبات.
             */
            'dimension_union' => array_values(array_unique(array_merge(...array_values($dimensions)))),
            'date_parameters' => ['from', 'to'],

            // الفروع والسنوات **مسطّحتان في الجذر**: مفتاح `branches`
            // نفسه هو القائمة، كما في `/campaigns/filters`
            // و`/team/filters`. Nesting هذه تحت `scope` يكسر
            // قارئ `data.branches` في بقية الشاشات، و`/leads/filters`
            // هو الاستثناء الوحيد في البنية — لا النموذج الذي
            // يُبنى عليه.
            ...Refs::scope(
                Branch::where('organization_id', $orgId)
                    ->whereIn('id', $branchIds ?: [0])
                    ->orderBy('sort')
                    ->orderBy('id')
                    ->get(),
                AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get(),
            ),

            /*
             * بلا تصفية بالحالة، وبنفس الفهرس بلا حدّ:
             * `campaignIds` (المستعمل في `index`) يقبل كل حملة في
             * المؤسسة. قائمة هنا أضيق منها — أو بحدّ 50 — تجعل
             * خيار يعرضه العميل مرفوضاً عنه عند أول طلب.
             * لذلك **بلا `limit`**؛ النموذج المقصود هو نفس
             * استعلام `campaignIds` لا ناقصٌ منه.
             */
            'campaigns' => AdsCampaign::where('organization_id', $orgId)
                ->orderByDesc('id')
                ->get(['id', 'name', 'status']),

            'branch_scope' => $this->coversAllBranches($request) ? 'all' : $branchIds,
        ]);
    }

    /**
     * نسخة مطابقة لتلك في ReportController (الويب) — نفس القاعدة
     * على نفس البيانات، فاختلافها بين المتحكمين يعني رقمين
     * مختلفين لنفس اللحظة على شاشتين.
     *
     * @param  array<string, mixed>  $data
     */
    private function hasData(string $tab, array $data): bool
    {
        if ($tab === 'overview') {
            // من عدّادات النطاق فقط. active_campaigns عدّاد على مستوى
            // المؤسسة لا يمرّ على نطاق الفروع، فلو حُسب هنا لأعلن
            // «فيه بيانات» لمستخدم لا يرى ولا صفّاً واحداً: اللوحة
            // تظهر مصمتةً ممتلئةً في آن. الفارق: العدّاد المعروض
            // ليس بالضرورة ما يحدّد حالة الفراغ.
            return ($data['leads'] ?? 0) > 0
                || ($data['visits_scheduled'] ?? 0) > 0
                || ($data['visits_completed'] ?? 0) > 0;
        }

        if ($tab === 'funnel' || $tab === 'sources') {
            return collect($data['rows'] ?? ($data['leads_by_source'] ?? []))->sum('count') > 0
                || ($tab === 'sources' && ($data['inquiries_by_channel'] ?? []) !== []);
        }

        if ($tab === 'opportunities') {
            return ($data['matrix'][0]['count'] ?? 0) > 0;
        }

        if ($tab === 'applications' || $tab === 'visits') {
            return ($data['total'] ?? 0) > 0;
        }

        if ($tab === 'capacity') {
            return ($data['rows'] ?? collect())->isNotEmpty();
        }

        return ($data['total'] ?? 0) > 0;
    }

    private function tab(Request $request): string
    {
        $tab = (string) $request->query('tab', 'overview');

        if (! in_array($tab, ReportService::tabs(), true)) {
            $this->failFilter('tab');
        }

        return $tab;
    }

    /* ------------------------------------------------------------------ */
    /* معاملات التصفية */
    /* ------------------------------------------------------------------ */

    /**
     * الأبعاد التي يقبلها كل تبويب.
     *
     * ليست زينة: `visits` بلا `academic_year_id` و`campaigns` بلا
     * `academic_year_id` أصلاً. قبول المعامل ثم تجاهله هو الصمت
     * الذي يمنعه هذا العقد في كل موضع آخر، فالبُعد غير المنطبق
     * يُرفض بكود صريح يسمّيه.
     */
    private const DIMENSIONS = [
        'overview' => ['branch', 'from', 'to', 'year', 'campaign'],
        'funnel' => ['branch', 'from', 'to', 'year', 'campaign'],
        'sources' => ['branch', 'from', 'to', 'year', 'campaign'],
        'opportunities' => ['branch', 'from', 'to', 'year', 'campaign'],
        'applications' => ['branch', 'from', 'to', 'year'],
        // الزيارات تقيس المدى على scheduled_at، وسنتها من الطلب.
        'visits' => ['branch', 'from', 'to'],
        'capacity' => ['branch', 'year'],
        // الحملات تقيس المدى على start_at، والسنة والحملة لا تُطبّقان.
        'campaigns' => ['from', 'to'],
    ];

    /**
     * يبني المرشِّح من معاملات الطلب بعد التحقق منها كلّها.
     */
    private function filter(Request $request, string $tab, int $orgId): ReportFilter
    {
        $supported = self::DIMENSIONS[$tab];

        $this->assertSupported($request, $supported);

        // الفرع: تقاطع مع نطاق المستخدم، لا استبدال له. طلب فرعٍ
        // خارج النطاق 422 لا 403 — المعرّف موجود لكن ليس له، والفرق
        // بين «لا تملك» و«ليس موجوداً» لا يظهر في التجميعات.
        $scope = $this->scopedBranchIds($request);
        $branchIds = $this->filterId($request, 'branch', $scope) !== null
            ? [(int) $request->query('branch')]
            : $scope;

        $yearId = in_array('year', $supported, true)
            ? $this->filterId($request, 'year', $this->yearIds($orgId))
            : null;

        $campaignId = in_array('campaign', $supported, true)
            ? $this->filterId($request, 'campaign', $this->campaignIds($orgId))
            : null;

        return ReportFilter::make(
            $orgId,
            $branchIds,
            $this->date($request, 'from'),
            $this->date($request, 'to'),
            $yearId,
            $campaignId,
        );
    }

    /**
     * يرفض معاملاً لا ينطبق على التبويب، مسمّياً البُعد لا القيمة.
     */
    private function assertSupported(Request $request, array $supported): void
    {
        foreach (['branch', 'from', 'to', 'year', 'campaign'] as $param) {
            $raw = $request->query($param);

            if ($raw === null || $raw === '') {
                continue;
            }

            if (! in_array($param, $supported, true)) {
                throw ApiException::fieldWithMeta(ErrorCode::FILTER_NOT_APPLICABLE, $param, [
                    'reason' => ErrorCode::FILTER_NOT_APPLICABLE,
                    'parameter' => $param,
                    'supported' => $supported,
                ]);
            }
        }
    }

    /**
     * تاريخ صالح أو 422 — لا DateTime يُبتلع نصاً ويصير null.
     */
    private function date(Request $request, string $param): ?Carbon
    {
        $raw = $request->query($param);

        if ($raw === null || $raw === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $raw)->startOfDay();
        } catch (\Throwable) {
            $this->failFilter($param, ErrorCode::INVALID_FIELD);
        }
    }

    /** @return array<int, int> */
    private function yearIds(int $orgId): array
    {
        return AcademicYear::where('organization_id', $orgId)->pluck('id')->map('intval')->all();
    }

    /** @return array<int, int> */
    private function campaignIds(int $orgId): array
    {
        return AdsCampaign::where('organization_id', $orgId)->pluck('id')->map('intval')->all();
    }
}
