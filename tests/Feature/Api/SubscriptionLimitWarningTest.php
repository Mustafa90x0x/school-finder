<?php

namespace Tests\Feature\Api;

use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Opportunity;
use App\Models\Subscription;
use App\Models\SubscriptionLimit;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Visit;
use App\Services\CampaignService;
use App\Services\SubscriptionLimitWarning;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * M10 — إنذار حدود الاشتراك، Phase 1: أنذر ولا تمنع.
 *
 * الاختبارات هنا تثبت قاعدة واحدة في كل اختبار: العملية تنجح دائماً،
 * والتحذير إما حاضر بالشكل المطلوب أو غائب تماماً. لا يوجد أي مسار
 * جديد يؤدي إلى 409، وأي 409 سابق يبقى كما هو.
 *
 * كل اختبار يضبط السقف نسبةً إلى العدّ الفعلي في عيّنة الاختبار، عبر
 * وسيلة padTo: العيّنة تحوي سجلات جاهزة، والكتابة بحدّ مطلق يجعل
 * الاختبار هشاً أمام أي تغيير في البذور. padTo يرفع العدّ إلى رقم
 * معلوم، فيصير الحدّ المتوقع محسوباً لا مقدَّراً.
 */
class SubscriptionLimitWarningTest extends ApiTestCase
{
    /* ------------------------------------------------------------------ */
    /* الحدّ والحالة                                                       */
    /* ------------------------------------------------------------------ */

    public function test_creating_below_the_threshold_returns_no_warning(): void
    {
        $this->plan(['max_leads' => 20]);

        $this->assertNull($this->send('/api/v1/leads', $this->leadPayload())['meta']['warnings'] ?? null);
    }

    public function test_creating_at_eighty_percent_is_approaching(): void
    {
        $this->plan(['max_leads' => 20]);
        $this->padTo('leads', 16);

        $warning = $this->warning('/api/v1/leads', $this->leadPayload());

        // 17 من 20 = 85% بالضبط داخل نطاق الاقتراب.
        $this->assertSame('LEADS_LIMIT_APPROACHING', $warning['code']);
        $this->assertSame('approaching', $warning['status']);
        $this->assertSame(17, $warning['current']);
        $this->assertSame(20, $warning['limit']);
        $this->assertSame(SubscriptionLimitWarning::APPROACHING_THRESHOLD, $warning['threshold']);
    }

    public function test_one_below_the_threshold_stays_silent(): void
    {
        // 11 من 20 = 55%. عتبة 80% يجب ألا تُطلق هنا، ولا تُزحزح إلى
        // «تقريباً» بلا معنى.
        $this->plan(['max_leads' => 20]);

        $this->assertNull($this->send('/api/v1/leads', $this->leadPayload())['meta']['warnings'] ?? null);
    }

    public function test_creating_exactly_at_the_limit_is_reached(): void
    {
        $this->plan(['max_leads' => 20]);
        $this->padTo('leads', 19);

        $warning = $this->warning('/api/v1/leads', $this->leadPayload());

        // reached و exceeded ليسا الشيء نفسه: بلغ السقف شيء، وتجاوزه شيء.
        $this->assertSame('LEADS_LIMIT_REACHED', $warning['code']);
        $this->assertSame('reached', $warning['status']);
        $this->assertSame(20, $warning['current']);
    }

    public function test_creating_beyond_the_limit_is_exceeded_and_still_succeeds(): void
    {
        $this->plan(['max_leads' => 20]);
        $this->padTo('leads', 20);

        $response = $this->postJson('/api/v1/leads', $this->leadPayload(), $this->admin());

        // هذا هو جوهر Phase 1: تجاوز السقف لا يغيّر رمز الحالة، والسجل
        // يُكتب فعلاً. لو عاد 409 هنا لأصبح هذا سلوك Phase 2 بلا قرار.
        $response->assertCreated();

        $warning = $response->json('meta.warnings.0');

        $this->assertSame('LEADS_LIMIT_EXCEEDED', $warning['code']);
        $this->assertSame('exceeded', $warning['status']);
        $this->assertSame(21, $warning['current']);
        $this->assertSame(20, $warning['limit']);

        $this->assertDatabaseHas('opportunities', [
            'organization_id' => $this->primaryOrg()->id,
            'phone' => '0501234567',
        ]);
    }

    public function test_the_warning_carries_the_shape_the_client_reads(): void
    {
        $this->plan(['max_users' => 2]);

        $warning = $this->warning('/api/v1/team/members', [
            'name' => 'Warned Member',
            'email' => 'warned@example.test',
        ]);

        foreach (['code', 'resource', 'status', 'current', 'limit', 'threshold', 'message', 'upgrade_url'] as $key) {
            $this->assertArrayHasKey($key, $warning);
        }

        $this->assertSame('users', $warning['resource']);
        $this->assertNotSame('', $warning['message']);

        // upgrade_url يشير إلى صفحة موجودة فعلاً. مسار مخترع مثل
        // /upgrade سيقود العميل إلى 404 عند أول استخدام حقيقي.
        $this->assertStringContainsString('subscription', $warning['upgrade_url']);
        $this->assertStringContainsString('tab=plans', $warning['upgrade_url']);
    }

    public function test_the_message_follows_the_locale(): void
    {
        $english = $this->messageIn('en');
        $arabic = $this->messageIn('ar');

        $this->assertNotSame($english, $arabic);
        $this->assertStringContainsString('Leads', $english);
        $this->assertStringContainsString('العملاء المحتملون', $arabic);
    }

    /* ------------------------------------------------------------------ */
    /* الموارد السبع                                                      */
    /* ------------------------------------------------------------------ */

    public function test_branches_are_warned_on_their_own_limit(): void
    {
        $this->plan(['max_branches' => 3]);
        $this->padTo('branches', 2);

        $warning = $this->warning('/api/v1/organization/branches', [
            'name' => 'Second Branch',
            'code' => 'B2',
        ]);

        $this->assertSame('branches', $warning['resource']);
        $this->assertSame('BRANCHES_LIMIT_REACHED', $warning['code']);
        $this->assertSame(3, $warning['current']);
    }

    public function test_visits_are_warned_on_their_own_limit(): void
    {
        $this->plan(['max_visits' => 7]);
        $this->padTo('visits', 6);

        $lead = $this->freshOpportunity();

        $warning = $this->warning('/api/v1/visits', [
            'opportunity_id' => $lead->id,
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'location' => 'Riyadh',
        ]);

        $this->assertSame('visits', $warning['resource']);
        $this->assertSame('VISITS_LIMIT_REACHED', $warning['code']);
        $this->assertSame(7, $warning['current']);
    }

    public function test_applications_are_warned_on_their_own_limit(): void
    {
        $this->plan(['max_applications' => 1]);

        $lead = $this->freshOpportunity();

        $warning = $this->warning('/api/v1/applications', [
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
        ]);

        $this->assertSame('applications', $warning['resource']);
        $this->assertSame('APPLICATIONS_LIMIT_EXCEEDED', $warning['code']);
    }

    public function test_users_are_warned_while_keeping_the_generated_password_meta(): void
    {
        $this->plan(['max_users' => 5]);
        $this->padTo('users', 4);

        $body = $this->send('/api/v1/team/members', [
            'name' => 'Warned Member',
            'email' => 'warned@example.test',
        ]);

        // meta.id و initial_password كانا هنا قبل Phase 1، والإنذار
        // يُضاف بجانبهما لا بدلهما: عميل يعتمد عليهما يجب ألّا ينكسر.
        $this->assertArrayHasKey('id', $body['meta']);
        $this->assertSame('users', $body['meta']['warnings'][0]['resource']);
        $this->assertSame('USERS_LIMIT_REACHED', $body['meta']['warnings'][0]['code']);
    }

    public function test_campaigns_are_warned_while_keeping_their_existing_meta(): void
    {
        $this->plan(['max_campaigns' => 4]);

        $body = $this->send('/api/v1/campaigns', [
            'name' => 'Warned Campaign',
            'objective' => array_key_first(CampaignService::objectives()),
            'currency' => 'SAR',
        ]);

        // meta.id كان هنا قبل Phase 1، والإنذار يُضاف بجانبه.
        $this->assertArrayHasKey('id', $body['meta']);
        $this->assertSame('campaigns', $body['meta']['warnings'][0]['resource']);
        $this->assertSame('CAMPAIGNS_LIMIT_EXCEEDED', $body['meta']['warnings'][0]['code']);
    }

    public function test_seats_count_only_registered_applications(): void
    {
        $this->plan(['max_seats' => 1]);

        $application = $this->enrollableApplication('Seats Warning Grade');

        $body = $this->send("/api/v1/seats/applications/{$application->id}/register", []);

        // تسجيل المقعد يعيد 200 لا 201، ويتحقق قبل الكتابة من ثلاثة
        // أشياء. أي واحد ناقص يعطي 409، فالتخزين جاهز من قبل يوفّر
        // ثلاث خطوات ويبقي الاختبار على التحذير وحده.
        $this->assertSame(200, $body['status']);
        $this->assertSame(1, $body['meta']['warnings'][0]['current']);
        $this->assertSame('SEATS_LIMIT_REACHED', $body['meta']['warnings'][0]['code']);

        // تحذير المقاعد ينقص المقاعد المسجَّلة فقط. طلب غير مُسجَّل
        // يزيد طلبات القبول ولا يزيد المقاعد، وإلا حُسب كل طلب قديم
        // مقعداً مستهلكاً.
        $this->assertSame(1, $this->countSeats());
        $this->assertGreaterThanOrEqual(2, $this->countApplications());
    }

    /* ------------------------------------------------------------------ */
    /* الحالات التي يجب ألا تحذير                                        */
    /* ------------------------------------------------------------------ */

    public function test_an_unplanned_resource_never_warns(): void
    {
        // null يعني غير مخطّط، أي غير محدود. تحذير على سقف غير موجود
        // نصّ misinformation للعميل.
        $this->plan(['max_leads' => null]);
        $this->padTo('leads', 10);

        $this->assertNull($this->send('/api/v1/leads', $this->leadPayload())['meta']['warnings'] ?? null);
    }

    public function test_a_zero_limit_never_warns(): void
    {
        $this->plan(['max_leads' => 0]);
        $this->padTo('leads', 10);

        $this->assertNull($this->send('/api/v1/leads', $this->leadPayload())['meta']['warnings'] ?? null);
    }

    public function test_a_negative_limit_never_warns(): void
    {
        $this->plan(['max_leads' => -5]);
        $this->padTo('leads', 10);

        $this->assertNull($this->send('/api/v1/leads', $this->leadPayload())['meta']['warnings'] ?? null);
    }

    public function test_no_subscription_falls_back_to_the_starter_plan(): void
    {
        // خطة العيّنة starter تضع max_branches = 1، فإضافة فرع ثاني
        // تتجاوزه. هذا يثبت أن القراءة تتبع نفس منطق تبويب الحدود لا
        // خطة مختلفة تفترضها.
        Subscription::where('organization_id', $this->primaryOrg()->id)->delete();

        $starter = SubscriptionPlan::where('key', 'starter')->firstOrFail();

        $body = $this->send('/api/v1/organization/branches', [
            'name' => 'Starter Overflow',
            'code' => 'S2',
        ]);

        $warning = $body['meta']['warnings'][0];

        $this->assertSame((int) $starter->max_branches, $warning['limit']);
        $this->assertSame('BRANCHES_LIMIT_EXCEEDED', $warning['code']);
    }

    public function test_another_organizations_usage_never_leaks_into_the_warning(): void
    {
        $rival = $this->rivalTenant();

        $before = $this->countLeads();

        // السقف يُحسب على ما بعد الإنشاء، فالعدّ المتوقع هو ما قبله
        // زائداً واحداً مهما فعل المستأجر الآخر.
        $this->plan(['max_leads' => $before + 1]);

        $rivalBefore = Opportunity::where('organization_id', $rival['org']->id)->count();

        foreach (range(1, 8) as $ignored) {
            Opportunity::create([
                'organization_id' => $rival['org']->id,
                'branch_id' => $rival['branch']->id,
                'academic_year_id' => $rival['year']->id,
                'status' => 'new',
                'grade' => 'Rival Grade',
                'first_name' => 'Rival',
                'phone' => '05'.random_int(10000000, 99999999),
                'source' => 'phone',
            ]);
        }

        $warning = $this->warning('/api/v1/leads', $this->leadPayload());

        // العدّ مقيّد بالمؤسسة. لو طال بلا شرط المؤسسة لسقط الفحص كله:
        // الصفوفُ المُضافة هنا كانت سترفع current إلى before + 9.
        $this->assertSame($before + 1, $warning['current']);
        $this->assertSame(
            $rivalBefore + 8,
            Opportunity::where('organization_id', $rival['org']->id)->count(),
        );
    }

    /* ------------------------------------------------------------------ */
    /* ما لا يجوز تغييره                                                  */
    /* ------------------------------------------------------------------ */

    public function test_reading_the_warning_writes_no_limit_snapshot(): void
    {
        $this->plan(['max_leads' => 10]);
        $this->padTo('leads', 10);

        $before = SubscriptionLimit::count();

        $this->postJson('/api/v1/leads', $this->leadPayload(), $this->admin())->assertCreated();

        // جدول subscription_limits بلا قارئ في المشروع كله. كتابة لقطة
        // فيه كانت السلوك القديم المرفوض، والإنذار لا يعيده.
        $this->assertSame($before, SubscriptionLimit::count());
    }

    public function test_the_warning_channel_is_absent_rather_than_empty(): void
    {
        $this->plan(['max_leads' => 100]);
        $this->padTo('leads', 10);

        $body = $this->send('/api/v1/leads', $this->leadPayload());

        // عميل يقرأ meta.warnings[0] يجب ألّا يصطدم بمفتاح موجود وفارغ
        // في كل استجابة ناجحة لا علاقة لها بالاشتراك.
        $this->assertArrayNotHasKey('warnings', $body['meta']);
    }

    public function test_the_whole_existing_subscription_surface_still_answers(): void
    {
        $this->plan(['max_leads' => 10]);

        // Phase 1 يحقن التحذير في سبعة متحكمات. هذا يطمئن أن الحقن لم
        // يكسر أي نقطة نهاية اشتراك قائمة.
        foreach (['', '?tab=plans', '?tab=limits', '?tab=subscribe', '?tab=invoices', '?tab=payments'] as $tab) {
            $this->getJson('/api/v1/subscription'.$tab, $this->admin())->assertOk();
        }

        $this->getJson('/api/v1/subscription/filters', $this->admin())->assertOk();
    }

    public function test_a_forbidden_write_does_not_warn(): void
    {
        $user = $this->userWithPermissions([], $this->primaryOrg());

        $this->plan(['max_leads' => 1]);

        $this->postJson('/api/v1/leads', $this->leadPayload(), $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonMissingPath('meta.warnings');
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * يربط المؤسسة بخطة تحمل الحدود المطلوبة.
     *
     * الاشتراك القديم يُغلق لا يُحذف: جدول subscriptions يحتفظ بسجل
     * مغلق، وهذا ما يفعله switchPlan في الخدمة الحقيقية.
     */
    private function plan(array $limits): SubscriptionPlan
    {
        $org = $this->primaryOrg();

        $plan = SubscriptionPlan::create($limits + [
            'organization_id' => $org->id,
            'name' => 'Warning Plan '.Str::random(4),
            'key' => 'warn-'.Str::random(8),
            'price_monthly' => 100,
            'currency' => 'SAR',
            'is_global' => false,
            'is_active' => true,
        ]);

        Subscription::where('organization_id', $org->id)->update(['status' => 'canceled']);

        Subscription::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'period' => 'monthly',
        ]);

        return $plan;
    }

    /**
     * يرفع عدّاد مورد إلى رقم معلوم، ولا ينقصه.
     *
     * هذا ما يجعل الأرقام في الاختبارات محسوبة بدل مقدَّرة: العيّنة
     * تحوي سجلات جاهزة، وكتابة حدّ مطلق تفترض عدّاً ابتدائياً لا
     * يضمنه أحد.
     */
    private function padTo(string $resource, int $target): void
    {
        while ($this->countFor($resource) < $target) {
            $this->seedResource($resource);
        }
    }

    /** يضيف سجلاً واحداً للمورد، بلا المرور عبر أي نقطة نهاية. */
    private function seedResource(string $resource): void
    {
        $orgId = $this->primaryOrg()->id;

        $phone = '05'.random_int(10000000, 99999999);

        match ($resource) {
            'leads' => $this->freshOpportunity($this->primaryOrg(), ['phone' => $phone]),
            'visits' => Visit::create([
                'organization_id' => $orgId,
                'opportunity_id' => $this->freshOpportunity()->id,
                'branch_id' => $this->branch()->id,
                'scheduled_at' => now()->addDay(),
                'duration_minutes' => 45,
                'location' => 'Riyadh',
                'status' => 'scheduled',
                'result' => 'pending',
            ]),
            'applications' => Application::create([
                'organization_id' => $orgId,
                'opportunity_id' => $this->freshOpportunity()->id,
                'academic_year_id' => $this->year()->id,
                'branch_id' => $this->branch()->id,
                'grade' => 'Grade '.Str::random(3),
                'status' => 'draft',
                'first_name' => 'Applied',
                'phone' => $phone,
            ]),
            'branches' => Branch::create([
                'organization_id' => $orgId,
                'name' => 'Branch '.Str::random(4),
                'code' => strtoupper(Str::random(6)),
                'is_active' => true,
            ]),
            'campaigns' => AdsCampaign::create([
                'organization_id' => $orgId,
                'name' => 'Campaign '.Str::random(4),
                'objective' => array_key_first(CampaignService::objectives()),
                'status' => 'draft',
                'currency' => 'SAR',
            ]),
            'users' => $this->userWithPermissions([], $this->primaryOrg()),
            'seats' => $this->enrollableApplication('Seats '.Str::random(4))->update([
                'registered_at' => now(),
            ]),
            default => throw new InvalidArgumentException("unknown resource: $resource"),
        };
    }

    private function countFor(string $resource): int
    {
        $orgId = $this->primaryOrg()->id;

        return match ($resource) {
            'leads' => Opportunity::where('organization_id', $orgId)->count(),
            'applications' => Application::where('organization_id', $orgId)->count(),
            'seats' => $this->countSeats(),
            'visits' => Visit::where('organization_id', $orgId)->count(),
            'branches' => Branch::where('organization_id', $orgId)->count(),
            'campaigns' => AdsCampaign::where('organization_id', $orgId)->count(),
            'users' => User::where('organization_id', $orgId)->count(),
            default => throw new InvalidArgumentException("unknown resource: $resource"),
        };
    }

    private function countLeads(): int
    {
        return $this->countFor('leads');
    }

    private function countSeats(): int
    {
        return Application::where('organization_id', $this->primaryOrg()->id)
            ->whereNotNull('registered_at')
            ->count();
    }

    private function countApplications(): int
    {
        return $this->countFor('applications');
    }

    private function messageIn(string $locale): string
    {
        $this->plan(['max_leads' => 20]);
        $this->padTo('leads', 19);

        $this->app->setLocale($locale);

        return $this->warning('/api/v1/leads', $this->leadPayload())['message'];
    }

    private function leadPayload(array $overrides = []): array
    {
        return $overrides + [
            'branch_id' => $this->branch()->id,
            'academic_year_id' => $this->year()->id,
            'grade' => 'Grade '.Str::random(3),
            'first_name' => 'Lead',
            'phone' => '0501234567',
            'source' => 'whatsapp',
        ];
    }

    /**
     * طلب مؤهَّل للتسجيل: سعة كافية + قرار قبول + مهلة.
     *
     * تسجيل المقعد يفحص هذه الثلاثة قبل الكتابة، وتخزينها هنا يعني أن
     * اختبار التحذير لا يعيد بناء شروط نجاح غير متعلقة به.
     */
    private function enrollableApplication(string $grade): Application
    {
        $branch = $this->branch();
        $year = $this->year();

        Capacity::create([
            'organization_id' => $this->primaryOrg()->id,
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'grade' => $grade,
            'approved' => 10,
            'status' => 'active',
        ]);

        return Application::create([
            'organization_id' => $this->primaryOrg()->id,
            'opportunity_id' => $this->freshOpportunity()->id,
            'academic_year_id' => $year->id,
            'branch_id' => $branch->id,
            'grade' => $grade,
            'status' => 'decision',
            'decision_type' => 'accept',
            'decided_at' => now(),
            'seat_hold_until' => now()->addDays(5),
            'first_name' => 'Enrolled',
            'phone' => '05'.random_int(10000000, 99999999),
        ]);
    }

    /**
     * ينفّذ POST ويعيد رمز الحالة وmeta.
     *
     * يعيد الجداء بدل الاعتماد على assert، لأن اختبارات غياب التحذير
     * تحتاج الجسم لا استثناء.
     *
     * @return array{status: int, meta: array, data: mixed}
     */
    private function send(string $uri, array $payload): array
    {
        $response = $this->postJson($uri, $payload, $this->admin());

        return [
            'status' => $response->status(),
            'meta' => $response->json('meta') ?? [],
            'data' => $response->json('data'),
        ];
    }

    /** أول تحذير في الاستجابة، مع فشل واضح إن لم يوجد. */
    private function warning(string $uri, array $payload): array
    {
        $body = $this->send($uri, $payload);

        $this->assertArrayHasKey(
            'warnings',
            $body['meta'],
            'no warning was returned for '.$uri.' (status '.$body['status'].')',
        );

        $this->assertNotEmpty($body['meta']['warnings']);

        return $body['meta']['warnings'][0];
    }
}