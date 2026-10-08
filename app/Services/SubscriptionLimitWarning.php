<?php

namespace App\Services;

use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Visit;

/**
 * إنذار حدود الاشتراك — Phase 1، قرار A: أنذر ولا تمنع.
 *
 * يُقرأ السقف والاستخدام بعد نجاح عملية الإنشاء، ويُعاد تحذير
 * في meta.warnings إن كان المورد قريباً من حدّه أو بلغه.
 *
 * ثلاث قواعد تحكم هذا الصنف:
 *
 * 1) الإنذار لا يمنع. لا يرمي استثناء ولا يغيّر رمز الحالة؛ العملية
 *    نجحت فعلاً والتحذير معلومة للعميل فقط. لا يوجد هنا أي مسار
 *    يؤدي إلى 409.
 *
 * 2) استعلام واحد لكل حالة. لا يُستدعى usage() الكامل ولا تُكتب لقطة
 *    في subscription_limits. العدّ يتم بعد نجاح الإنشاء، فتُحسب
 *    القيمة بما فيها السجل الجديد: العميل يسأل "كم بقي لي".
 *
 * 3) السقف الفارغ يعني غير مخطّط، أي غير محدود، فلا تحذير. أما الصفر
 *    أو السالب فهو حدّ فاسد في البيانات، ولا يُبنى عليه نصيحة.
 *
 * لا يلمس alert_on_limit: حقل بلا مستهلك، وربطه هنا يعني إعطاءه
 * دلالة جديدة في قرار لم يُتخذ بعد (Phase 2).
 */
class SubscriptionLimitWarning
{
    /**
     * نسبة الاقتراب — 80% من السقف.
     *
     * قيمة واحدة في مكان واحد: أي تغيير لاحق لها يغيّر سلوك كل
     * الموارد السبعة معاً، وهذا مقصود.
     */
    public const APPROACHING_THRESHOLD = 0.8;

    /**
     * المورد إلى عمود السقف وجدول العدّ.
     *
     * المقاعد استثناء مقصود: السجل المُسجَّل فقط هو المقعد المستهلك،
     * وإلا حُسب كل طلب قديم مقعداً. هذا نفس تعريف usage() حتى لا
     * تختلف القراءة عن اللوحة.
     *
     * @var array<string, array{0: string, 1: class-string}>
     */
    private const RESOURCES = [
        'branches' => ['max_branches', Branch::class],
        'leads' => ['max_leads', Opportunity::class],
        'visits' => ['max_visits', Visit::class],
        'applications' => ['max_applications', Application::class],
        'seats' => ['max_seats', Application::class],
        'campaigns' => ['max_campaigns', AdsCampaign::class],
        'users' => ['max_users', User::class],
    ];

    public function __construct(private readonly BillingService $billing) {}

    /**
     * تحذير مورد واحد بعد الإنشاء، أو null إن لا تحذير.
     *
     * يُستدعى بعد نجاح الإنشاء مباشرة. السقف المقروء هنا هو سقف
     * الخطة نفسها التي يعرضها تبويب الحدود.
     */
    public function forResource(User $actor, string $resource): ?array
    {
        if (! isset(self::RESOURCES[$resource])) {
            return null;
        }

        [$limitColumn, $model] = self::RESOURCES[$resource];

        $limit = $this->limitFor($actor, $limitColumn);

        // غير مخطّط يعني غير محدود فلا تحذير. والحدّ الفاسد لا يُبنى
        // عليه تحذير: النصيحة المبنية على حدّ معطوب أسوأ من عدمها.
        if ($limit === null || $limit <= 0) {
            return null;
        }

        $current = $this->countFor($actor, $resource, $model);

        $status = $this->status($current, $limit);

        if ($status === null) {
            return null;
        }

        return $this->warning($resource, $status, $current, $limit);
    }

    /**
     * meta.warnings جاهزة للإلحاق بالغلاف.
     *
     * مصفوفة فارغة إن لا تحذير، فيبقى السطر في المتحكم واحداً ولا
     * يكثر الشرط في سبعة مواضع. والغلافconsidered meta الفارغة
     * لاشيء، فلا يظهر مفتاح warnings فارغاً في الاستجابة.
     */
    public function metaFor(User $actor, string $resource): array
    {
        $warning = $this->forResource($actor, $resource);

        return $warning === null ? [] : ['warnings' => [$warning]];
    }

    /**
     * سقف المورد من خطة الاشتراك الحالية.
     *
     * نفس منطق usage(): خطة الاشتراك، وإلا خطة starter العامة.
     */
    private function limitFor(User $actor, string $limitColumn): ?int
    {
        $subscription = $this->billing->currentSubscription($actor);

        $plan = $subscription?->plan ?? SubscriptionPlan::where('key', 'starter')->first();

        if ($plan === null) {
            return null;
        }

        $limit = $plan->{$limitColumn};

        return $limit === null ? null : (int) $limit;
    }

    /**
     * عدّاد واحد موجّه، بلا تحميل ولا تجميع.
     */
    private function countFor(User $actor, string $resource, string $model): int
    {
        $query = $model::where('organization_id', $actor->organization_id);

        if ($resource === 'seats') {
            $query->whereNotNull('registered_at');
        }

        return $query->count();
    }

    /**
     * حالة الحدّ، أو null إن لا تحذير يستحق.
     *
     * reached و exceeded منفصلان عمداً: العميل يحتاج أن يعرف أنه بلغ
     * السقف بالضبط أنه تجاوزه. ضمّهما يخلط حالتين مختلفتين.
     */
    private function status(int $current, int $limit): ?string
    {
        if ($current > $limit) {
            return 'exceeded';
        }

        if ($current === $limit) {
            return 'reached';
        }

        if ($current / $limit >= self::APPROACHING_THRESHOLD) {
            return 'approaching';
        }

        return null;
    }

    /**
     * شكل التحذير، نفس البنية لكل مورد.
     *
     * threshold مذكور دائماً ليقرأ العميل القاعدة من الاستجابة نفسها
     * ولا يسأل عن مصدر الرقم 80.
     *
     * upgrade_url يشير إلى صفحة الخطط الموجودة فعلاً. لا يوجد مسار
     * ترقية في المشروع، ولا يُختلق عنوان قد يقود المستخدم إلى صفحة
     * غير موجودة.
     */
    private function warning(string $resource, string $status, int $current, int $limit): array
    {
        return [
            'code' => strtoupper($resource).'_LIMIT_'.strtoupper($status),
            'resource' => $resource,
            'status' => $status,
            'current' => $current,
            'limit' => $limit,
            'threshold' => self::APPROACHING_THRESHOLD,
            'message' => __('messages.subscription.limit_warning_'.$status, [
                'current' => $current,
                'limit' => $limit,
                'resource' => __('messages.subscription.usage_labels.'.$resource),
            ]),
            'upgrade_url' => route('subscription.index', ['tab' => 'plans']),
        ];
    }
}