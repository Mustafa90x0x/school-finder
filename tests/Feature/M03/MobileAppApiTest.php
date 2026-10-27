<?php

namespace Tests\Feature\M03;

use App\Models\MessageTemplate;
use App\Services\InquiryService;
use App\Services\OpportunityService;

/**
 * إضافات تطبيق الهاتف على /api/v1 — كلها إضافية لا تغيّر حقلاً قائماً:
 * عروض «غدًا/بعد غد» وأزرار الصف في الزيارات، أرقام «العمل المطلوب» المنظّمة،
 * معاينة المحادثة في قائمة الاستفسارات، القوالب من ملف العميل، والتذكير بالموعد.
 */
class MobileAppApiTest extends M03TestCase
{
    public function test_visit_list_has_daily_views_and_row_actions(): void
    {
        $h = $this->admin();
        $tomorrow = $this->liveVisit(now()->addDay()->setTime(10, 30));
        $this->liveVisit(now()->addDays(2)->setTime(12, 0));

        $response = $this->getJson('/api/v1/visits?tab=tomorrow', $h)->assertOk()
            ->assertJsonPath('meta.tab', 'tomorrow')
            ->assertJsonStructure(['meta' => ['counts' => ['today', 'tomorrow', 'day_after', 'upcoming', 'past', 'cancelled']]]);

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($tomorrow->id, $ids);

        $row = collect($response->json('data'))->firstWhere('id', $tomorrow->id);
        $this->assertFalse($row['actions']['attend']['ok']);
        $this->assertNotNull($row['actions']['attend']['why']);
        $this->assertTrue($row['can_remind']);
        $this->assertSame($tomorrow->reference, $row['reference']);

        $this->getJson('/api/v1/visits?tab=day_after', $h)->assertOk()->assertJsonPath('meta.tab', 'day_after');
    }

    public function test_dashboard_work_carries_structured_numbers(): void
    {
        $work = $this->getJson('/api/v1/dashboard/overview', $this->admin())->assertOk()->json('data.work');

        foreach (['open', 'waiting_us', 'needs_first_reply', 'unassigned', 'oldest_open_at'] as $key) {
            $this->assertArrayHasKey($key, $work['inquiries']);
        }
        $this->assertArrayHasKey('oldest_idle_days', $work['unassigned']);
        $this->assertIsArray($work['overdue']['by_member']);
    }

    public function test_inquiry_threads_carry_their_last_message_and_assignee(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $lead->forceFill(['guardian_name' => 'منى الشريف'])->save();
        $root = app(OpportunityService::class)->addInquiry($admin, $lead, ['channel' => 'whatsapp', 'direction' => 'in', 'content' => 'هل يوجد مقعد؟']);
        app(InquiryService::class)->assign($admin, $root, $admin->id);
        app(InquiryService::class)->recordReply($admin, $root, ['content' => 'أهلاً بكِ']);

        $rows = $this->getJson('/api/v1/leads?tab=inquiries&inquiry_view=open&per_page=50', $this->admin())->assertOk()->json('data');
        $row = collect($rows)->firstWhere('id', $root->id);

        $this->assertNotNull($row);
        $this->assertSame('أهلاً بكِ', $row['last_message']['content']);
        $this->assertSame('out', $row['last_message']['direction']);
        $this->assertSame($admin->id, $row['assignee']['id']);
        $this->assertSame('منى الشريف', $row['opportunity']['guardian_name']);
        $this->assertNotNull($row['last_inbound_at']);
    }

    public function test_lead_templates_and_visit_reminder(): void
    {
        $h = $this->admin();
        $lead = $this->freshOpportunity();

        $this->getJson("/api/v1/leads/{$lead->id}/templates", $h)->assertOk()->assertJsonStructure(['data']);

        $visit = $this->liveVisit(now()->addDay());
        $reminders = MessageTemplate::where('organization_id', $visit->organization_id)->where('scenario', 'visit_reminder');
        $activeIds = (clone $reminders)->where('is_active', true)->pluck('id');

        // بلا قالب «تذكير بالزيارة» مفعّل: رفض صريح لا إرسال صامت.
        (clone $reminders)->update(['is_active' => false]);
        $this->postJson("/api/v1/visits/{$visit->id}/remind", [], $h)->assertStatus(422);

        // مع القالب المعتمد المزروع: يُرسل ويُعاد اسم القالب.
        if ($activeIds->isNotEmpty()) {
            MessageTemplate::whereIn('id', $activeIds)->update(['is_active' => true]);
            $this->postJson("/api/v1/visits/{$visit->id}/remind", [], $h)->assertCreated()
                ->assertJsonPath('meta.template.channel', fn ($c) => is_string($c) && $c !== '');
        }

        // موعد بدأ: لا تذكير.
        $past = $this->liveVisit(now()->subHour());
        $this->postJson("/api/v1/visits/{$past->id}/remind", [], $h)->assertStatus(422);
    }

    public function test_sending_from_the_phone_requires_the_communications_permission(): void
    {
        $lead = $this->freshOpportunity();
        $visit = $this->liveVisit(now()->addDay());
        $template = MessageTemplate::where('organization_id', $lead->organization_id)->value('id') ?? 1;

        // M02/M03 كاملة بلا M12: يعمل في ملفه وزياراته، ولا يرسل قوالب ولا تذكيرات.
        $noComms = $this->tokenFor($this->branchScopedUser(
            [$this->branch()->id, $this->secondBranch()->id],
            ['m02.screen', 'm02.record', 'm03.screen', 'm03.record'],
        ));
        $this->getJson("/api/v1/leads/{$lead->id}", $noComms)->assertOk();
        $this->getJson("/api/v1/leads/{$lead->id}/templates", $noComms)->assertForbidden();
        $this->postJson("/api/v1/leads/{$lead->id}/templates/{$template}/send", [], $noComms)->assertForbidden();
        $this->postJson("/api/v1/visits/{$visit->id}/remind", [], $noComms)->assertForbidden();

        // شاشة M12 بلا سجلها: يرى القوالب ولا يرسل.
        // (نطاق فروع مختلف عن الأول: بريد المستخدم المولَّد مشتق من النطاق.)
        $readOnly = $this->tokenFor($this->branchScopedUser(
            [$this->branch()->id],
            ['m02.screen', 'm02.record', 'm03.screen', 'm03.record', 'm12.screen'],
        ));
        $this->getJson("/api/v1/leads/{$lead->id}/templates", $readOnly)->assertOk();
        $this->postJson("/api/v1/leads/{$lead->id}/templates/{$template}/send", [], $readOnly)->assertForbidden();
        $this->postJson("/api/v1/visits/{$visit->id}/remind", [], $readOnly)->assertForbidden();
    }
}
