<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use Illuminate\Support\Str;

/**
 * سجل النشاط — GET /activity و /activity/{entityType}/{entityId}.
 *
 * هذا المسار يجيب عن سؤالين لم يكن لهما طريق قبله: «ماذا حدث
 * في المؤسسة؟» و«ماذا حدث لهذا العميل؟». الاختبارات تغطّي ما لا
 * يظهر في شاشة واحدة:
 *
 * - الصلاحية `m09.audit.view` لا `m{nn}.screen`: القارئ يقرأ سجل
 *   وحدات قد لا يملك شاشتها أصلاً.
 * - النطاق يُفحص مرّتين: على الكيان (هل هو لي؟) وعلى سجلّاته.
 * - `entity_type` مُترجَم من قائمة بيضاء، فلا مسار يقود إلى جدول
 *   باسم حرّ من العميل.
 */
class ActivityApiTest extends ApiTestCase
{
    /* ------------------------------------------------------------------ */
    /* القائمة                                                              */
    /* ------------------------------------------------------------------ */

    public function test_the_feed_is_paginated_instead_of_capped_at_two_hundred(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->log(['action' => 'paginated.probe.'.$i]);
        }

        // بحث على بادئة الاختبار: البذور تترك سجلات كثيرة، فلا
        // يصحّ أن يُعدّ كل ما في المؤسسة ولا أن يُعدّ الاختبار وحده.
        $search = 'search=paginated.probe';

        $response = $this->getJson('/api/v1/activity?per_page=2&'.$search, $this->admin())
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonPath('meta.pagination.per_page', 2);

        $this->assertTrue(
            $response->json('meta.pagination.has_more'),
            'بلا `has_more` لا يستطيع العميل الوصول للصفحات الباقية.'
        );
        $this->assertSame(2, $response->json('meta.pagination.last_page'));

        // والصفحة الثانية تصل فعلاً لا تعيد الصفحة الأولى.
        $page2 = $this->getJson('/api/v1/activity?per_page=2&page=2&'.$search, $this->admin())
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame(
            [],
            array_intersect(
                array_column($response->json('data'), 'id'),
                array_column($page2->json('data'), 'id'),
            )
        );
    }

    public function test_the_feed_can_be_narrowed_by_module_action_and_date(): void
    {
        $marker = 'probe.'.Str::random(8);

        $this->log(['action' => $marker.'.created', 'module' => 'M02']);
        $this->log(['action' => $marker.'.canceled', 'module' => 'M10']);
        $this->log(['action' => $marker.'.created', 'module' => 'M02', 'created_at' => now()->subMonths(3)]);

        $search = 'search='.$marker;

        $this->getJson('/api/v1/activity?module=M02&'.$search, $this->admin())
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 2);

        // M10 مع نفس البحث: لا شيء — فالوحدة عامل مستقل لا بديل.
        $this->getJson('/api/v1/activity?module=M10&'.$search, $this->admin())
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/activity?action='.$marker.'.canceled&'.$search, $this->admin())
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $today = now()->toDateString();

        $this->getJson('/api/v1/activity?from='.$today.'&'.$search, $this->admin())
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_an_unknown_module_is_rejected_by_name(): void
    {
        $this->getJson('/api/v1/activity?module=M99', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_FILTER);
    }

    public function test_the_feed_never_shows_a_rival_organizations_activity(): void
    {
        $rival = $this->rivalTenant(['M09']);

        $marker = 'rival.'.Str::random(8);

        $rivalLog = AuditLog::create([
            'organization_id' => $rival['org']->id,
            'action' => $marker,
            'module' => 'M09',
        ]);

        $this->log(['action' => $marker]);

        // نفس الإجراء في مؤسستين: البحث يجد واحداً لا اثنين.
        $response = $this->getJson('/api/v1/activity?search='.$marker, $this->admin())
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertNotContains(
            $rivalLog->id,
            array_column($response->json('data'), 'id'),
            'سجل مؤسسة أخرى يظهر في خلطنا بين نفس الإجراءين.'
        );
    }

    public function test_search_looks_inside_action_and_entity_fields(): void
    {
        $marker = 'srch'.Str::random(6);

        $this->log([
            'action' => $marker.'.paid',
            'entity_type' => 'invoices',
            'entity_id' => '4242',
        ]);

        $this->getJson('/api/v1/activity?search='.$marker, $this->admin())
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // البحث في الأعمدة الثلاثة لا في `action` وحدها.
        $this->getJson('/api/v1/activity?search=4242&'.urlencode($marker), $this->admin())
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/activity?search=invoices&'.urlencode($marker), $this->admin())
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحيات                                                            */
    /* ------------------------------------------------------------------ */

public function test_reading_requires_the_audit_permission_not_a_module_screen(): void
    {
        // m09.screen وحده لا يكفي: قراءة سجل التدقيق صلاحية مستقلة،
        // ومنحها مع كل شاشة يجعل كل مستخدم مدققاً.
        $withScreenOnly = $this->userWithPermissions(
            [['key' => 'm09.screen']],
            $this->primaryOrg(),
        );

        $this->getJson('/api/v1/activity?per_page=1', $this->tokenFor($withScreenOnly))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', ErrorCode::NO_MODULE_PERMISSION);
    }

    /**
     * المفتاح الأدقّ وحده يكفي للقائمة والخط الزمني معاً.
     *
     * لا `m09.screen` هنا: الصلاحية تُفحص بـ`assertKey` في المتحكم،
     * فاشتراط الشاشة كان سيربط قراءة السجل بوجود شاشة الفريق.
     */
    public function test_the_audit_permission_alone_reads_the_feed_and_a_timeline(): void
    {
        $withAudit = $this->userWithPermissions(
            [['key' => 'm09.audit.view']],
            $this->primaryOrg(),
        );

        $headers = $this->tokenFor($withAudit);

        $this->getJson('/api/v1/activity?per_page=1', $headers)->assertOk();

        $lead = $this->opportunity();

        $this->getJson('/api/v1/activity/opportunities/'.$lead->id, $headers)->assertOk();
    }

    /**
     * مستخدم بلا أي صلاحية على M08 يقرأ نشاط عميل.
     *
     * ربط القراءة بوحدة السجل كان سيمنعه ذلك: يتبع عميلاً ولا
     * يحتاج شاشة التقارير أصلاً. هذا الفحص هو السبب الذي خرج
     * المسار من تحت `api.module:*`.
     */
    public function test_audit_permission_reads_a_lead_without_any_reports_permission(): void
    {
        $reader = $this->userWithPermissions(
            [['key' => 'm09.audit.view']],
            $this->primaryOrg(),
        );

        $lead = $this->opportunity();

        $this->log(['action' => 'lead.created', 'entity_type' => $lead->getMorphClass(), 'entity_id' => $lead->id]);

        $this->getJson(
            '/api/v1/activity/opportunities/'.$lead->id,
            $this->tokenFor($reader),
        )->assertOk()->assertJsonPath('meta.pagination.total', 1);
    }

    public function test_guests_are_rejected_with_401(): void
    {
        $this->getJson('/api/v1/activity')->assertUnauthorized();
        $this->getJson('/api/v1/activity/opportunities/1')->assertUnauthorized();
    }

    /* ------------------------------------------------------------------ */
    /* الخط الزمني                                                           */
    /* ------------------------------------------------------------------ */

    public function test_a_timeline_returns_that_record_s_events_oldest_first(): void
    {
        $lead = $this->opportunity();
        $morph = $lead->getMorphClass();

        $this->log(['action' => 'lead.created', 'entity_type' => $morph, 'entity_id' => $lead->id, 'created_at' => now()->subDay()]);
        $this->log(['action' => 'lead.stage_changed', 'entity_type' => $morph, 'entity_id' => $lead->id]);
        $this->log(['action' => 'visit.completed', 'entity_type' => $morph, 'entity_id' => $lead->id, 'created_at' => now()->addHour()]);

        // سجلّ عميل آخر: لا يظهر في خط هذا العميل.
        $other = Opportunity::where('organization_id', $this->primaryOrg()->id)
            ->where('id', '!=', $lead->id)
            ->firstOrFail();

        $this->log(['action' => 'lead.created', 'entity_type' => $other->getMorphClass(), 'entity_id' => $other->id]);

        $response = $this->getJson('/api/v1/activity/opportunities/'.$lead->id, $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonPath('meta.entity.type', 'opportunities')
            ->assertJsonPath('meta.entity.id', $lead->id);

        $actions = array_column($response->json('data'), 'action');

        $this->assertSame(
            ['lead.created', 'lead.stage_changed', 'visit.completed'],
            $actions,
            'القارئ يمرّ على الخط زمنياً ولا يريد الأحدث في الأسفل.'
        );
    }

    /**
     * `entity_type` نصّ حرّ في الجدول، والعميل يمرّره في المسار.
     *
     * بلا ترجمة، `resolve()` يبني صنفاً من اسم يأتي من الطلب.
     * الاختبار يثبت أن القائمة المغلقة ترفضه بـ404 قبل أي بحث.
     */
    public function test_an_entity_type_outside_the_allow_list_is_404_not_a_query(): void
    {
        $response = $this->getJson(
            '/api/v1/activity/App%5CModels%5CUser/1',
            $this->admin(),
        )->assertNotFound();

        $this->getJson('/api/v1/activity/permissions/1', $this->admin())->assertNotFound();
        $this->getJson('/api/v1/activity/settings/1', $this->admin())->assertNotFound();
    }

    public function test_a_rival_record_timeline_is_404_and_leaks_nothing(): void
    {
        $rival = $this->rivalTenant(['M09']);

        $rivalLog = AuditLog::create([
            'organization_id' => $rival['org']->id,
            'action' => 'rival.action',
            'entity_type' => $rival['opportunity']->getMorphClass(),
            'entity_id' => $rival['opportunity']->id,
        ]);

        $this->getJson(
            '/api/v1/activity/opportunities/'.$rival['opportunity']->id,
            $this->admin(),
        )->assertNotFound();

        $this->assertSame(1, AuditLog::query()->where('id', $rivalLog->id)->count());
    }

    public function test_a_missing_record_is_404(): void
    {
        $this->getJson('/api/v1/activity/opportunities/999999', $this->admin())->assertNotFound();
    }

    /**
     * سجلٌّ بلا `organization_id` لا يصل إلى خطّ أحد.
     *
     * العمود ليس nullable في الاستخدام السليم لكن الاستعلام لا
     * يفترضه: الحقل يُكتب من الجلسة، وolder صفّ أو صفّ نُقل
     * بين مؤسستين يعيد هنا سجلات لا يملكها أحد.
     */
    public function test_an_orphan_log_row_is_not_visible_in_a_timeline(): void
    {
        $lead = $this->opportunity();

        AuditLog::create([
            'organization_id' => $this->primaryOrg()->id,
            'action' => 'lead.created',
            'entity_type' => $lead->getMorphClass(),
            'entity_id' => $lead->id,
        ]);

        AuditLog::query()->update(['organization_id' => null]);

        $this->getJson('/api/v1/activity/opportunities/'.$lead->id, $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 0);
    }

    /**
     * سجلٌ بفرع داخل النطاق يُقرأ، وبفرع خارجه يُرفض.
     *
     * الفحص ليس «لكل الكيانات نفس القاعدة»: القوالب إعدادات
     * مؤسسة بلا `branch_id` أصلاً، فرفضها على مدير نطاقه فرع واحد
     * يجعل سجل الاعتماد مخفياً عنه بلا سبب.
     */
    public function test_branch_scope_is_enforced_on_records_that_carry_one_and_ignored_on_those_that_do_not(): void
    {
        $template = MessageTemplate::create([
            'organization_id' => $this->primaryOrg()->id,
            'name' => 'Timeline Template',
            'scenario' => 'welcome',
            'channel' => 'sms',
            'body' => 'body',
        ]);

        $inside = $this->opportunity();
        $outside = $this->freshOpportunity();

        $outOfScopeBranch = Branch::create([
            'organization_id' => $this->primaryOrg()->id,
            'name' => 'Second Branch',
            'code' => 'BR-'.Str::random(6),
        ]);

        $outside->update(['branch_id' => $outOfScopeBranch->id]);

        $auditor = $this->branchScopedUser([$inside->branch_id], ['m09.audit.view'], $this->primaryOrg());
        $headers = $this->tokenFor($auditor);

        foreach ([[$template, 'message_templates'], [$inside, 'opportunities']] as [$record, $type]) {
            $this->log([
                'action' => 'test.logged',
                'entity_type' => $record->getMorphClass(),
                'entity_id' => $record->id,
            ]);
        }

        // بلا branch_id: داخل المؤسسة فيُقرأ بلا فحص فروع.
        $this->getJson('/api/v1/activity/message_templates/'.$template->id, $headers)
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1);

        // فرع في النطاق: يُقرأ.
        $this->getJson('/api/v1/activity/opportunities/'.$inside->id, $headers)
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1);

        // فرع خارج النطاق: 403 لا 404 — السجل موجود داخل المؤسسة
        // ولا حقّ في-reachingه.
        $this->getJson('/api/v1/activity/opportunities/'.$outside->id, $headers)
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', ErrorCode::BRANCH_OUT_OF_SCOPE);
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات                                                              */
    /* ------------------------------------------------------------------ */

    /** @param array<string, mixed> $attrs */
    private function log(array $attrs = []): AuditLog
    {
        return AuditLog::create($attrs + [
            'organization_id' => $this->primaryOrg()->id,
            'action' => 'test.action',
            'module' => 'M09',
            'created_at' => now(),
        ]);
    }
}