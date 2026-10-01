<?php

namespace Tests\Feature\Api;

use App\Models\Opportunity;
use App\Models\Visit;

/**
 * M03 — الزيارات عبر الـ API.
 *
 * القواعد التي يختبرها هذا الملف، لا شكل الاستجابة فقط:
 * - الزيارة اختيارية: جدول الزيارات لا يُشتقّ منه شيء في M04.
 * - «أُكملت» و«أُلغيت» نهائيتان ولا تعودان.
 * - إكمال الزيارة يرفع مرحلة الفرصة إلى «زيارة» إلى الأمام فقط.
 * - البحث يمرّ على Opportunity لأن الزيارة لا تحمل اسم العميل.
 */
class VisitApiTest extends ApiTestCase
{
    public function test_visits_list_is_paginated_with_tab_counters(): void
    {
        $response = $this->getJson('/api/v1/visits?tab=past', $this->admin());

        $response->assertOk()->assertJsonStructure([
            'data' => [[
                'id', 'opportunity_id', 'status', 'status_label', 'status_color', 'is_terminal',
                'scheduled_at', 'duration_minutes', 'location',
                'result', 'result_label', 'has_result', 'cancel_reason',
                'branch', 'responsible', 'opportunity',
            ]],
            'meta' => [
                'tab',
                'counts' => ['today', 'upcoming', 'past', 'cancelled'],
                'pagination' => ['current_page', 'per_page', 'total', 'has_more'],
            ],
        ])->assertJsonPath('meta.tab', 'past');
    }

    public function test_counters_are_computed_before_filters_so_a_search_does_not_shrink_them(): void
    {
        $all = $this->getJson('/api/v1/visits?tab=past', $this->admin())
            ->assertOk()->json('meta.counts.past');

        $filtered = $this->getJson('/api/v1/visits?tab=past&search=zzzznotathing', $this->admin())
            ->assertOk()->assertJsonCount(0, 'data')
            ->json('meta.counts.past');

        $this->assertSame($all, $filtered, 'a search term must not rewrite the tab counters');
    }

    public function test_an_unknown_tab_is_rejected_not_silently_defaulted(): void
    {
        $this->getJson('/api/v1/visits?tab=whatever', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'tab');
    }

    public function test_scheduling_a_visit_creates_a_scheduled_visit_deriving_its_branch_from_the_lead(): void
    {
        $lead = $this->opportunity();

        $response = $this->postJson('/api/v1/visits', [
            'opportunity_id' => $lead->id,
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'location' => 'مبنى الإدارة',
            'notes' => 'جولة على المرافق',
        ], $this->admin());

        $response->assertCreated()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.result', 'pending')
            ->assertJsonPath('data.has_result', false)
            // الفرع يُشتق من الفرصة لا من جسم الطلب.
            ->assertJsonPath('data.branch_id', $lead->branch_id);

        $this->assertDatabaseHas('visits', [
            'id' => $response->json('data.id'),
            'opportunity_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'status' => 'scheduled',
        ]);
    }

    public function test_a_visit_cannot_be_scheduled_on_a_lead_from_another_tenant(): void
    {
        $rival = $this->rivalTenant();

        $this->postJson('/api/v1/visits', [
            'opportunity_id' => $rival['opportunity']->id,
            'scheduled_at' => now()->addDay()->toDateTimeString(),
        ], $this->admin())
            ->assertNotFound();

        $this->assertSame(0, Visit::where('opportunity_id', $rival['opportunity']->id)->count());
    }

    public function test_a_responsible_from_another_tenant_is_rejected_by_validation(): void
    {
        $rival = $this->rivalTenant();

        $this->postJson('/api/v1/visits', [
            'opportunity_id' => $this->opportunity()->id,
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'responsible_id' => $rival['user']->id,
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'responsible_id');
    }

    public function test_completing_a_visit_records_the_result_and_advances_the_lead_stage(): void
    {
        [$visit, $lead] = $this->visit(['status' => 'scheduled'], ['status' => 'new']);

        $this->patchJson('/api/v1/visits/'.$visit->id.'/complete', [
            'result' => 'attended',
            'notes' => 'انطباع إيجابي',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.is_terminal', true)
            ->assertJsonPath('data.result', 'attended')
            ->assertJsonPath('data.has_result', true);

        $this->assertDatabaseHas('opportunities', ['id' => $lead->id, 'status' => 'visit']);
    }

    public function test_a_completed_visit_is_terminal_and_cannot_be_cancelled(): void
    {
        [$visit] = $this->visit(['status' => 'completed', 'result' => 'attended']);

        $this->patchJson('/api/v1/visits/'.$visit->id.'/cancel', [
            'cancel_reason' => 'تغيّر الرأي',
        ], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', 'invalid_transition')
            ->assertJsonPath('errors.0.field', 'status');

        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'status' => 'completed']);
    }

    public function test_a_cancelled_visit_is_terminal_and_cannot_be_completed(): void
    {
        [$visit] = $this->visit(['status' => 'cancelled', 'cancel_reason' => 'اعتذار ولي الأمر']);

        $this->patchJson('/api/v1/visits/'.$visit->id.'/complete', [
            'result' => 'attended',
        ], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', 'invalid_transition');

        $this->assertDatabaseHas('visits', ['id' => $visit->id, 'status' => 'cancelled']);
    }

    public function test_completing_without_a_result_is_rejected(): void
    {
        [$visit] = $this->visit(['status' => 'scheduled']);

        $this->patchJson('/api/v1/visits/'.$visit->id.'/complete', [], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'result');
    }

    public function test_cancelling_records_the_reason_and_keeps_the_lead_stage_unchanged(): void
    {
        [$visit, $lead] = $this->visit(['status' => 'scheduled'], ['status' => 'new']);

        $this->patchJson('/api/v1/visits/'.$visit->id.'/cancel', [
            'cancel_reason' => 'اعتذار ولي الأمر',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancel_reason', 'اعتذار ولي الأمر');

        // الإلغاء لا يحرّك مرحلة للوراء ولا للأمام.
        $this->assertDatabaseHas('opportunities', ['id' => $lead->id, 'status' => 'new']);
    }

    public function test_search_matches_the_client_through_the_lead_not_the_visit(): void
    {
        // اسم العميل لا وجود له في جدول الزيارات إطلاقاً — لا
        // first_name ولا last_name. فالبحث ليمرّ عبر العلاقة، وإلا
        // استُرجع صفر نتيجة لاسم موجود فعلاً في قاعدة البيانات.
        [$visit, $lead] = $this->visit(
            ['status' => 'scheduled', 'scheduled_at' => now()->addDay()],
            ['first_name' => 'Raina', 'last_name' => 'Qasim'],
        );

        // tab=upcoming ضروري: التبويب الافتراضي «اليوم»، والزيارة
        // غداً فلا تظهر في «اليوم» مهما صحّ البحث.
        $this->getJson('/api/v1/visits?tab=upcoming&search='.urlencode('Raina'), $this->admin())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visit->id);
    }

    public function test_a_rival_visit_is_invisible_in_the_list_and_404_on_read(): void
    {
        $rival = $this->rivalTenant();

        $rivalVisit = Visit::create([
            'organization_id' => $rival['org']->id,
            'opportunity_id' => $rival['opportunity']->id,
            'branch_id' => $rival['branch']->id,
            'scheduled_at' => now()->addDay(),
            'status' => 'scheduled',
        ]);

        $ids = $this->getJson('/api/v1/visits?tab=upcoming', $this->admin())
            ->assertOk()->json('data.*.id');

        $this->assertNotContains($rivalVisit->id, $ids);

        $this->getJson('/api/v1/visits/'.$rivalVisit->id, $this->admin())
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'not_found');
    }

    public function test_rival_list_returns_only_their_own_visits(): void
    {
        $rival = $this->rivalTenant();

        $rivalVisit = Visit::create([
            'organization_id' => $rival['org']->id,
            'opportunity_id' => $rival['opportunity']->id,
            'branch_id' => $rival['branch']->id,
            'scheduled_at' => now()->addDay(),
            'status' => 'scheduled',
        ]);

        $this->getJson('/api/v1/visits?tab=upcoming', $this->tokenFor($rival['user']))
            ->assertOk()
            ->assertJsonPath('data.0.id', $rivalVisit->id)
            ->assertJsonCount(1, 'data');
    }

    public function test_filters_expose_visit_states_results_and_responsibles(): void
    {
        $this->getJson('/api/v1/visits/filters', $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'reference' => ['branches', 'academic_years'],
                    'tabs',
                    'statuses' => [['key', 'label', 'color', 'is_terminal']],
                    'results' => [['key', 'label']],
                    'responsibles' => [['id', 'name']],
                ],
            ]);
    }

    public function test_a_listing_sorts_soonest_first_by_default(): void
    {
        $lead = $this->freshOpportunity();

        $later = Visit::create([
            'organization_id' => $lead->organization_id,
            'opportunity_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'scheduled_at' => now()->addDays(9),
            'status' => 'scheduled',
        ]);

        $sooner = Visit::create([
            'organization_id' => $lead->organization_id,
            'opportunity_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'scheduled_at' => now()->addDay(),
            'status' => 'scheduled',
        ]);

        // «الأحدث» خطأ هنا: أقرب موعد قادم هو ما يحتاجه الموظف أولاً.
        // والبحث بهاتف هذه الفرصة يحصر النتيجة في صفّينا، و tab=upcoming
        // لأن الافتراضي «اليوم».
        $this->getJson('/api/v1/visits?tab=upcoming&search='.urlencode($lead->phone), $this->admin())
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $sooner->id)
            ->assertJsonPath('data.1.id', $later->id);
    }

    public function test_an_explicit_sort_dir_overrides_the_default_direction(): void
    {
        $lead = $this->freshOpportunity();

        foreach ([3, 5, 7] as $offset) {
            Visit::create([
                'organization_id' => $lead->organization_id,
                'opportunity_id' => $lead->id,
                'branch_id' => $lead->branch_id,
                'scheduled_at' => now()->addDays($offset),
                'status' => 'scheduled',
            ]);
        }

        $desc = $this->getJson('/api/v1/visits?tab=upcoming&search='.urlencode($lead->phone).'&sort_dir=desc', $this->admin())
            ->assertOk()->json('data');

        $this->assertCount(3, $desc);

        $times = array_column($desc, 'scheduled_at');

        $sorted = $times;
        rsort($sorted);

        $this->assertSame($sorted, $times);
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحيات */
    /* ------------------------------------------------------------------ */

    public function test_reading_requires_the_screen_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M01', 'key' => 'm01.screen'],
        ]);

        $this->getJson('/api/v1/visits', $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm03.screen');
    }

    public function test_writing_requires_the_record_permission(): void
    {
        // القارئ لا يجدول ولا يُكمل ولا يُلغي: M03 كان بلا أي فحص
        // كتابة فكان m03.screen وحده يفتح الجدولة والتغيير.
        //
        // المستخدم في مؤسسة المديرة لا في مؤسسة أخرى: لولا ذلك
        // لردّ العزل 404 قبل فحص الصلاحية، فنجيب عن سؤال آخر.
        $user = $this->userWithPermissions([
            ['module' => 'M03', 'key' => 'm03.screen'],
        ], $this->primaryOrg());

        $headers = $this->tokenFor($user);

        $this->getJson('/api/v1/visits', $headers)->assertOk();

        $opportunity = $this->freshOpportunity($this->primaryOrg());

        $this->postJson('/api/v1/visits', [
            'opportunity_id' => $opportunity->id,
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm03.record');

        $this->assertDatabaseMissing('visits', ['opportunity_id' => $opportunity->id]);

        // على زيارة قائمة: الإكمال والإلغاء محجوبان بالمستوى نفسه.
        [$visit] = $this->visit();

        $this->patchJson("/api/v1/visits/{$visit->id}/complete", [
            'result' => 'attended',
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm03.record');

        $this->patchJson("/api/v1/visits/{$visit->id}/cancel", [
            'cancel_reason' => 'لا داعي',
        ], $headers)
            ->assertForbidden();

        $this->assertSame('scheduled', $visit->fresh()->status);
    }
}
