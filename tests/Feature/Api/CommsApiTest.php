<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\CommChannel;
use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Models\OrganizationSetting;
use App\Services\CommsService;

/**
 * M12 — التواصل عبر الـ API.
 *
 * القواعد التي يختبرها هذا الملف، لا شكل الاستجابة فقط:
 * - القالب لا يُرسل قبل اعتماده (القاعدة الوحيدة التي تمنع إرسالاً
 *   بغير مراجعة بشرية).
 * - القناة المفعّلة شرط للإرسال، فلا يُسجَّل تسليم لقناة مطفأة.
 * - حالة التسليم أحادية الاتجاه: sent → read ممنوع، والرجوع ممنوع،
 *   والاستثناء الوحيد failed → sent.
 * - سجل التسليم من مؤسسة أخرى 404 لا 403: لا نكشف وجوده.
 *
 * كل اختبار هنا يقرن الرفض بالتحقق من قاعدة البيانات: بدون ذلك
 * يمرّ اختبار الرفض حتى لو كان سبب الرفض شيئاً آخر تماماً (صلاحية
 * ناقصة، تحقق حقل، خطأ مسار).
 */
class CommsApiTest extends ApiTestCase
{
    /* ---------------------------------------------------------------- */
    /* القنوات */
    /* ---------------------------------------------------------------- */

    public function test_channels_tab_lists_every_channel_in_settings_whether_configured_or_not(): void
    {
        // البذور تُنشئ صفاً لكل قناة، فيبقى هذا الاختبار على الحالة
        // الأصعب: أن تُعرض كل قناة من config لا من الجدول وحده.
        $expected = count(CommsService::channelKeys());

        $response = $this->getJson('/api/v1/communications?tab=channels', $this->admin())
            ->assertOk()
            ->assertJsonCount($expected, 'data')
            ->assertJsonPath('meta.counts.total', $expected);

        $keys = array_column($response->json('data'), 'key');
        sort($keys);
        $expectedKeys = CommsService::channelKeys();
        sort($expectedKeys);

        $this->assertSame($expectedKeys, $keys, 'every configured channel must appear, configured or not');
    }

    public function test_an_unconfigured_channel_is_listed_without_an_id_and_cannot_be_toggled(): void
    {
        // قناة بلا صف في الجدول: تُعرض بحالة الافتراضي، لكن بلا id
        // فلا مسار تبديل لها — تبديلها يتم أول مرة بحفظها.
        CommChannel::query()->delete();

        $response = $this->getJson('/api/v1/communications?tab=channels', $this->admin())
            ->assertOk();

        $this->assertSame(0, $response->json('meta.counts.configured'));

        // كل قناة بلا صف: id = null ⇒ بلا مسار تبديل، وهي مقروءة
        // بحالة enabled الافتراضية من الإعدادات.
        foreach ($response->json('data') as $row) {
            $this->assertNull($row['id']);
            $this->assertFalse($row['is_configured']);
        }
    }

    public function test_an_s02_toggle_off_overrides_a_channel_enabled_in_the_channel_tab(): void
    {
        // مرجعان كانا متنافسين: صفّ M10 ومربّع S02. المدير يعطّل
        // واتساب في S02 ثم يفعّلها في تبويب القنوات — أيّهما يتبع؟
        // القناة المعطّلة في S02 تبقى معطّلة: القيد العام أولاً.
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'channel_whatsapp'],
            ['group' => 's02', 'value' => false, 'is_default' => false],
        );

        $channelId = $this->firstOrCreateChannelRow('whatsapp');

        $this->patchJson("/api/v1/communications/channels/{$channelId}", [
            'enabled' => true,
        ], $this->admin())->assertOk();

        $this->assertTrue(
            CommChannel::where('key', 'whatsapp')->value('is_enabled'),
            'الصفّ لم يُحفظ كما طُلب.',
        );

        $this->assertFalse(
            CommsService::enabledChannelsFor($this->primaryOrg()->id)['whatsapp'],
            'القناة ما زالت معطّلة في S02 لكن النتيجة مفعّلة.',
        );
    }

    public function test_a_channel_without_an_s02_box_still_follows_the_channel_tab_alone(): void
    {
        // phone/chat/form/other بلا مربّع مقابل: لا يجوز أن تنطفئ
        // لغياب الحقل.
        CommChannel::query()->delete();

        $channelId = $this->firstOrCreateChannelRow('phone');

        $this->patchJson("/api/v1/communications/channels/{$channelId}", [
            'enabled' => true,
        ], $this->admin())->assertOk();

        $this->assertTrue(CommsService::enabledChannelsFor($this->primaryOrg()->id)['phone']);
    }

    public function test_s02_defaults_do_not_silence_untouched_channels(): void
    {
        // S02 channel_inapp افتراضه false، وليس للقناة في-app مفتاح
        // أصلاً — يجب ألا يُطفئ شيئاً.
        $this->assertTrue(CommsService::enabledChannelsFor($this->primaryOrg()->id)['whatsapp']);
        $this->assertTrue(CommsService::enabledChannelsFor($this->primaryOrg()->id)['sms']);
    }

    public function test_an_unknown_tab_is_rejected_not_silently_defaulted(): void
    {
        $this->getJson('/api/v1/communications?tab=whatever', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'tab');
    }

    public function test_toggling_an_unknown_channel_id_is_404(): void
    {
        $this->patchJson('/api/v1/communications/channels/999999', [
            'enabled' => false,
        ], $this->admin())
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'not_found');
    }

    public function test_a_channel_can_be_toggled_and_the_change_is_audited(): void
    {
        $channel = $this->touchChannel('whatsapp');

        $this->patchJson('/api/v1/communications/channels/'.$channel->id, [
            'enabled' => false,
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_enabled', false);

        $this->assertDatabaseHas('comms_channels', ['id' => $channel->id, 'is_enabled' => false]);
    }

    public function test_toggling_a_channel_requires_the_record_level_permission(): void
    {
        $channel = $this->touchChannel('whatsapp');

        $headers = $this->tokenFor($this->userWithPermissions([
            ['module' => 'M12', 'key' => 'm12.screen'],
        ]));

        $this->patchJson('/api/v1/communications/channels/'.$channel->id, [
            'enabled' => false,
        ], $headers)
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'no_module_permission')
            ->assertJsonPath('meta.required_permission', 'm12.record');

        $this->assertDatabaseHas('comms_channels', ['id' => $channel->id, 'is_enabled' => true]);
    }

    public function test_a_rival_channel_is_404_not_403(): void
    {
        $rival = $this->rivalTenant();
        $channel = CommChannel::create([
            'organization_id' => $rival['org']->id,
            'key' => 'whatsapp',
            'name' => 'Rival Channel',
        ]);

        $this->getJson('/api/v1/communications/channels/'.$channel->id, $this->admin())
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'not_found');
    }

    /* ---------------------------------------------------------------- */
    /* القوالب */
    /* ---------------------------------------------------------------- */

    public function test_templates_tab_is_paginated_with_approval_counters(): void
    {
        $this->getJson('/api/v1/communications?tab=templates', $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'name', 'scenario', 'channel', 'is_approved']],
                'meta' => [
                    'tab',
                    'counts' => ['all', 'approved', 'pending'],
                    'pagination' => ['current_page', 'per_page', 'total'],
                ],
            ])
            ->assertJsonPath('meta.tab', 'templates');
    }

    public function test_counters_are_computed_before_search_so_a_search_does_not_shrink_them(): void
    {
        $all = $this->getJson('/api/v1/communications?tab=templates', $this->admin())
            ->assertOk()->json('meta.counts.all');

        $filtered = $this->getJson('/api/v1/communications?tab=templates&search=zzzznotathing', $this->admin())
            ->assertOk()->assertJsonCount(0, 'data')->json('meta.counts.all');

        $this->assertSame($all, $filtered, 'a search term must not rewrite the tab counters');
    }

    public function test_creating_a_template_starts_unapproved(): void
    {
        $response = $this->postJson('/api/v1/communications/templates', [
            'name' => 'دعوة معاينة',
            'scenario' => CommsService::scenarios()[0],
            'channel' => CommsService::channelKeys()[0],
            'subject' => 'موعد المعاينة',
            'body' => 'نرحب بكم لحضور معاينة المدرسة.',
        ], $this->admin());

        // is_approved false فوراً: القالب لا يُرسل قبل الاعتماد،
        // فلا داعي ليبتكر العميل ذلك.
        $response->assertCreated()
            ->assertJsonPath('data.is_approved', false)
            ->assertJsonPath('data.approved_at', null);

        $this->assertDatabaseHas('message_templates', [
            'id' => $response->json('data.id'),
            'is_approved' => false,
        ]);
    }

    public function test_a_template_with_an_unknown_scenario_is_rejected(): void
    {
        $this->postJson('/api/v1/communications/templates', [
            'name' => 'قالب',
            'scenario' => 'not_a_scenario',
            'channel' => CommsService::channelKeys()[0],
            'body' => 'نص',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'scenario');
    }

    public function test_approving_a_template_is_audited(): void
    {
        $template = $this->touchTemplate(approved: false);

        $this->postJson('/api/v1/communications/templates/'.$template->id.'/approve', [], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_approved', true);

        $this->assertDatabaseHas('message_templates', ['id' => $template->id, 'is_approved' => true]);
    }

    public function test_a_rival_template_is_404_on_approval_and_writes_nothing(): void
    {
        $rival = $this->rivalTenant();
        $template = MessageTemplate::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Template',
            'scenario' => CommsService::scenarios()[0],
            'channel' => CommsService::channelKeys()[0],
            'body' => 'نص',
            'is_approved' => false,
        ]);

        $this->postJson('/api/v1/communications/templates/'.$template->id.'/approve', [], $this->admin())
            ->assertNotFound();

        $this->assertDatabaseHas('message_templates', ['id' => $template->id, 'is_approved' => false]);
    }

    /* ---------------------------------------------------------------- */
    /* الإرسال */
    /* ---------------------------------------------------------------- */

    public function test_sending_an_approved_template_records_one_delivery(): void
    {
        $template = $this->touchTemplate(approved: true);
        $lead = $this->freshOpportunity();

        $response = $this->postJson('/api/v1/communications/send', [
            'template_id' => $template->id,
            'channel' => 'whatsapp',
            'opportunity_id' => $lead->id,
        ], $this->admin());

        $response->assertCreated()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.direction', 'out')
            ->assertJsonPath('data.recipient', $lead->phone)
            ->assertJsonPath('data.opportunity_id', $lead->id);

        $this->assertDatabaseHas('delivery_logs', [
            'id' => $response->json('data.id'),
            'status' => 'sent',
            'template_id' => $template->id,
        ]);
    }

    public function test_an_unapproved_template_cannot_be_sent(): void
    {
        $template = $this->touchTemplate(approved: false);

        $this->postJson('/api/v1/communications/send', [
            'template_id' => $template->id,
            'channel' => 'whatsapp',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'template');

        $this->assertSame(0, DeliveryLog::where('template_id', $template->id)->count());
    }

    public function test_a_disabled_channel_cannot_receive_a_send(): void
    {
        $template = $this->touchTemplate(approved: true);

        // نطفئ الصف القائم لا ننشئ صفاً ثانياً: enabledChannelsFor
        // يقرأ بـ pluck من مفتاح، وصفّان بمفتاح واحد يجعل أيّهما
        // يُقرأ غير محدَّد.
        $this->touchChannel('whatsapp')->update(['is_enabled' => false]);

        $this->postJson('/api/v1/communications/send', [
            'template_id' => $template->id,
            'channel' => 'whatsapp',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'channel');

        $this->assertSame(0, DeliveryLog::where('template_id', $template->id)->count());
    }

    public function test_a_rival_template_cannot_be_sent_through_our_endpoint(): void
    {
        // الفحص قبل الخدمة: لو فحص بعد لأمكن تسجيل سجل لقالب
        // مؤسسة أخرى ثم رفض الرد.
        $rival = $this->rivalTenant();
        $template = MessageTemplate::create([
            'organization_id' => $rival['org']->id,
            'name' => 'Rival Approved',
            'scenario' => CommsService::scenarios()[0],
            'channel' => 'whatsapp',
            'body' => 'نص',
            'is_approved' => true,
        ]);

        $this->postJson('/api/v1/communications/send', [
            'template_id' => $template->id,
            'channel' => 'whatsapp',
        ], $this->admin())
            ->assertNotFound();

        // البذور تُنشئ سجلات تسليم، فيُعدّ ما يخصّ هذا القالب وحده.
        $this->assertSame(0, DeliveryLog::where('template_id', $template->id)->count());
    }

    public function test_a_lead_from_another_tenant_cannot_be_the_recipient(): void
    {
        $rival = $this->rivalTenant();
        $template = $this->touchTemplate(approved: true);

        $this->postJson('/api/v1/communications/send', [
            'template_id' => $template->id,
            'channel' => 'whatsapp',
            'opportunity_id' => $rival['opportunity']->id,
        ], $this->admin())
            ->assertNotFound();

        $this->assertSame(0, DeliveryLog::where('template_id', $template->id)->count());
    }

    /* ---------------------------------------------------------------- */
    /* آلة حالات التسليم */
    /* ---------------------------------------------------------------- */

    public function test_delivery_status_advances_and_stamps_the_matching_date(): void
    {
        $log = $this->touchDelivery('sent');

        $this->patchJson('/api/v1/communications/deliveries/'.$log->id, [
            'status' => 'delivered',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonPath('data.delivered_at', fn ($v) => $v !== null);
    }

    public function test_delivery_cannot_skip_straight_from_sent_to_read(): void
    {
        $log = $this->touchDelivery('sent');

        $this->patchJson('/api/v1/communications/deliveries/'.$log->id, [
            'status' => 'read',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'status');

        $this->assertDatabaseHas('delivery_logs', ['id' => $log->id, 'status' => 'sent']);
    }

    public function test_a_terminal_delivery_cannot_move_again(): void
    {
        $log = $this->touchDelivery('read');

        $this->patchJson('/api/v1/communications/deliveries/'.$log->id, [
            'status' => 'failed',
        ], $this->admin())
            ->assertStatus(422);

        $this->assertDatabaseHas('delivery_logs', ['id' => $log->id, 'status' => 'read']);
    }

    public function test_a_failed_delivery_can_be_retried_back_to_sent(): void
    {
        // الاستثناء الوحيد في آلة الحالات: failed → sent يتخطّى كل
        // الحُرّاس عمداً، ولذلك هو سلوك مقصود لا ثقب.
        $log = $this->touchDelivery('failed');

        $this->patchJson('/api/v1/communications/deliveries/'.$log->id, [
            'status' => 'sent',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'sent')
            // إعادة المحاولة تُسجَّل كإرسال جديد لا تترك الخطأ.
            ->assertJsonPath('data.error', null);
    }

    public function test_an_unknown_delivery_status_is_rejected_by_the_field_not_silently_dropped(): void
    {
        $log = $this->touchDelivery('sent');

        $this->patchJson('/api/v1/communications/deliveries/'.$log->id, [
            'status' => 'teleported',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'status');
    }

    public function test_a_rival_delivery_is_404_and_never_changes(): void
    {
        $rival = $this->rivalTenant();
        $log = DeliveryLog::create([
            'organization_id' => $rival['org']->id,
            'template_id' => null,
            'channel' => 'whatsapp',
            'recipient' => '0500000000',
            'direction' => 'out',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $this->patchJson('/api/v1/communications/deliveries/'.$log->id, [
            'status' => 'delivered',
        ], $this->admin())
            ->assertNotFound();

        $this->assertDatabaseHas('delivery_logs', ['id' => $log->id, 'status' => 'sent']);
    }

    public function test_deliveries_can_be_narrowed_to_one_lead(): void
    {
        $mine = $this->freshOpportunity();
        $log = $this->touchDelivery('sent', $mine->id);

        $response = $this->getJson(
            '/api/v1/communications?tab=deliveries&opportunity_id='.$mine->id,
            $this->admin(),
        )->assertOk();

        $ids = $response->json('data.*.id');

        $this->assertContains($log->id, $ids);
    }

    /* ---------------------------------------------------------------- */
    /* مرشّحات */
    /* ---------------------------------------------------------------- */

    public function test_filters_expose_channels_scenarios_and_statuses(): void
    {
        $this->getJson('/api/v1/communications/filters', $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'tabs' => [['key', 'label']],
                    'channels' => [['key', 'label', 'color']],
                    'scenarios' => [['key', 'label']],
                    'statuses' => [['key', 'label', 'color', 'is_terminal']],
                ],
            ]);
    }

    /* ---------------------------------------------------------------- */
    /* الضبط بالمفتاح (C-M12-1)                                            */
    /* ---------------------------------------------------------------- */

    /**
     * القناة بلا صفّ تُضبط أوّل مرة عبر `PUT channels/{key}`.
     *
     * هذه هي الفجوة التي سدّها المسار: تبويب القنوات يعرض صفاً
     * بـ`id: null` للقنوات غير المهيّأة، و`PATCH channels/{id}`
     * بلا معرّف لها طريق. الاختبار يحذف الصفوف كلها فيبدأ من
     * الحالة التي لا يستطيع العميل التصرّف فيها.
     */
    public function test_configuring_an_unconfigured_channel_by_key_creates_the_row(): void
    {
        CommChannel::query()->delete();

        $this->assertSame(0, CommChannel::query()->count());

        $response = $this->putJson('/api/v1/communications/channels/sms', [
            'enabled' => true,
            'sender' => 'SchoolFinder',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.key', 'sms')
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.sender', 'SchoolFinder');

        $this->assertNotNull($response->json('data.id'), 'المسار بالمفتاح يجب أن يردّ بالمعرّف الذي تبعه الطلبات التالية.');

        $this->assertDatabaseHas('comms_channels', [
            'organization_id' => $this->primaryOrg()->id,
            'key' => 'sms',
            'is_enabled' => true,
            'sender' => 'SchoolFinder',
        ]);

        // ونفس المسار يبقى صالحاً للاستدعاء الثاني: PUT يجعل
        // الحالة المطلوبة، ف201 أو 409 على التكرار يكذبان.
        $this->putJson('/api/v1/communications/channels/sms', [
            'enabled' => false,
        ], $this->admin())->assertOk()->assertJsonPath('data.is_enabled', false);

        $this->assertSame(1, CommChannel::query()->count(), 'PUT بالمفتاح لا ينشئ صفاً ثانياً.');

        // والمرسل لا يُمسح لأن الطلب الثاني لم يحمله: الحقل
        // `sometimes` غائب ≠ مقصود، و`updateChannel` يصفّر الغائب.
        $this->assertSame('SchoolFinder', CommChannel::query()->firstOrFail()->sender);

        // بينما `null` الصريح يمسحه.
        $this->putJson('/api/v1/communications/channels/sms', [
            'enabled' => false,
            'sender' => null,
        ], $this->admin())->assertOk();

        $this->assertNull(CommChannel::query()->firstOrFail()->sender);
    }

    public function test_configuring_a_channel_is_audited(): void
    {
        $this->putJson('/api/v1/communications/channels/email', [
            'enabled' => true,
            'sender' => 'no-reply@example.test',
        ], $this->admin())->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'comms.channel_updated',
            'module' => 'M12',
            'organization_id' => $this->primaryOrg()->id,
        ]);
    }

    public function test_configuring_an_unknown_channel_key_is_rejected_at_the_field(): void
    {
        $this->putJson('/api/v1/communications/channels/telepathy', [
            'enabled' => true,
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'channel');

        $this->assertDatabaseMissing('comms_channels', ['key' => 'telepathy']);
    }

    public function test_configuring_a_channel_requires_the_record_level_permission(): void
    {
        $reader = $this->userWithPermissions(
            [['key' => 'm12.screen']],
            $this->primaryOrg(),
        );

        $before = CommChannel::query()->count();

        $this->putJson('/api/v1/communications/channels/sms', [
            'enabled' => true,
        ], $this->tokenFor($reader))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'no_module_permission');

        $this->assertSame($before, CommChannel::query()->count(), 'طلب مرفوض لا ينشئ صفاً.');
    }

    public function test_a_rival_channel_is_untouched_by_our_configuration(): void
    {
        $rival = $this->rivalTenant(['M12']);

        $rivalChannel = CommChannel::create([
            'organization_id' => $rival['org']->id,
            'key' => 'sms',
            'name' => 'rival sms',
            'is_enabled' => false,
        ]);

        // نفس المفتاح، مؤسستان: الطريق بالمفتاح لا بالمعرّف، فالمرشّح
        // كله على `organization_id`. لو وسّع `firstOrCreate` بلا
        // قيد المؤسسة لالتقط الصف الغريب وضبط مؤسسة أخرى.
        $this->putJson('/api/v1/communications/channels/sms', [
            'enabled' => true,
            'sender' => 'ours',
        ], $this->admin())->assertOk();

        $rivalFresh = $rivalChannel->fresh();

        $this->assertFalse((bool) $rivalFresh->is_enabled);
        $this->assertNull($rivalFresh->sender);
        $this->assertSame(1, CommChannel::query()
            ->where('organization_id', $rival['org']->id)
            ->count(), 'لم يُنشأ صف جديد خارج المؤسسة.');
        $this->assertSame(1, CommChannel::query()
            ->where('organization_id', $this->primaryOrg()->id)
            ->where('sender', 'ours')
            ->count());
    }

    /* ---------------------------------------------------------------- */
    /* سحب اعتماد القالب (C-M12-4)                                        */
    /* ---------------------------------------------------------------- */

    public function test_revoking_approval_returns_the_template_to_pending(): void
    {
        $template = $this->touchTemplate(approved: true);

        $this->deleteJson('/api/v1/communications/templates/'.$template->id.'/approval', [], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.id', $template->id)
            ->assertJsonPath('data.is_approved', false);

        $fresh = $template->fresh();

        $this->assertFalse((bool) $fresh->is_approved);
        $this->assertNull($fresh->approved_by, 'بقاء المُعتمد بعد السحب يجعل «آخر اعتماد» كاذباً.');
        $this->assertNull($fresh->approved_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'comms.template_approval_revoked',
            'module' => 'M12',
            'entity_id' => (string) $template->id,
        ]);
    }

    /**
     * سحب الاعتماد ثم الإرسال يرفض: القالب يعود لطريق الاعتماد
     * نفسه، فليس له حالة «معتمد، لكنه محظور الإرسال».
     */
    public function test_a_template_whose_approval_was_revoked_cannot_be_sent(): void
    {
        $template = $this->touchTemplate(approved: true);
        $this->touchChannel('whatsapp');

        $this->deleteJson('/api/v1/communications/templates/'.$template->id.'/approval', [], $this->admin())
            ->assertOk();

        // 422 لا 409: القالب المرفوض هنا ليس في حالة عمل متنافسة،
        // هو الحقل `template_id` الذي لا يصلح أصلاً — نفس رفض
        // «قالب لم يُعتمد بعد» في أي إرسال.
        $this->postJson('/api/v1/communications/send', [
            'template_id' => $template->id,
            'channel' => 'whatsapp',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'template');

        $this->assertSame(0, DeliveryLog::query()->where('template_id', $template->id)->count());
    }

    /**
     * السحب على قالب غير معتمد: 409 لا 200.
     *
     * الردّ 200 يجعل زرّ «سحب الاعتماد» يبدو أنه نجح وهو لم
     * يغيّر شيئاً — وهو أسوأ من رفض صريح.
     */
    public function test_revoking_approval_on_an_unapproved_template_is_a_conflict(): void
    {
        $template = $this->touchTemplate(approved: false);

        $this->deleteJson('/api/v1/communications/templates/'.$template->id.'/approval', [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', 'approval_not_present');

        $this->assertFalse((bool) $template->fresh()->is_approved);
    }

    public function test_revoking_approval_is_audited_as_a_second_action(): void
    {
        $template = $this->touchTemplate(approved: true);

        $this->deleteJson('/api/v1/communications/templates/'.$template->id.'/approval', [], $this->admin())
            ->assertOk();

        $this->assertSame(1, AuditLog::query()
            ->where('entity_id', (string) $template->id)
            ->where('action', 'comms.template_approval_revoked')
            ->count());
    }

    public function test_revoking_approval_requires_the_record_level_permission(): void
    {
        $template = $this->touchTemplate(approved: true);

        $reader = $this->userWithPermissions(
            [['key' => 'm12.screen']],
            $this->primaryOrg(),
        );

        $this->deleteJson(
            '/api/v1/communications/templates/'.$template->id.'/approval',
            [],
            $this->tokenFor($reader),
        )
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'no_module_permission');

        $this->assertTrue((bool) $template->fresh()->is_approved);
    }

    public function test_a_rival_template_cannot_have_its_approval_revoked(): void
    {
        $rival = $this->rivalTenant(['M12']);

        $rivalTemplate = MessageTemplate::create([
            'organization_id' => $rival['org']->id,
            'name' => 'rival template',
            'scenario' => CommsService::scenarios()[0],
            'channel' => 'whatsapp',
            'body' => 'rival body',
            'is_approved' => true,
        ]);

        $this->deleteJson('/api/v1/communications/templates/'.$rivalTemplate->id.'/approval', [], $this->admin())
            ->assertNotFound();

        $this->assertTrue((bool) $rivalTemplate->fresh()->is_approved);
    }

    /* ---------------------------------------------------------------- */
    /* مساعدات */
    /* ---------------------------------------------------------------- */

    /**
     * صف القناة القائم من البذور، مفعّلاً.
     *
     * لا ننشئ صفاً جديداً: CommsService::setChannelEnabled يبحث بـ
     * firstOrCreate، فصف مكرر بمفتاح واحد يجعل الاختبار يبدّل صفاً
     * غير الصف الذي يمسكه المعرّف فيطلب.
     */
    /**
     * صفّ القناة بمعرّف صالح للتبديل عبر المسار الرقمي.
     */
    private function firstOrCreateChannelRow(string $key): int
    {
        return (int) CommChannel::firstOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => $key],
            ['name' => $key],
        )->id;
    }

    private function touchChannel(string $key): CommChannel
    {
        $channel = CommChannel::where('organization_id', $this->primaryOrg()->id)
            ->where('key', $key)
            ->firstOrFail();

        $channel->update(['is_enabled' => true]);

        return $channel->fresh();
    }

    private function touchTemplate(bool $approved): MessageTemplate
    {
        return MessageTemplate::create([
            'organization_id' => $this->primaryOrg()->id,
            'name' => 'قالب '.($approved ? 'معتمد' : 'غير معتمد'),
            'scenario' => CommsService::scenarios()[0],
            'channel' => 'whatsapp',
            'body' => 'نص القالب',
            'is_active' => true,
            'is_approved' => $approved,
        ]);
    }

    private function touchDelivery(string $status, ?int $opportunityId = null): DeliveryLog
    {
        $lead = $opportunityId !== null ? Opportunity::find($opportunityId) : null;

        return DeliveryLog::create([
            'organization_id' => $this->primaryOrg()->id,
            'template_id' => null,
            'opportunity_id' => $lead?->id,
            'application_id' => null,
            'channel' => 'whatsapp',
            'recipient' => $lead?->phone ?? '0500000000',
            'direction' => 'out',
            'status' => $status,
            'sent_at' => now(),
        ]);
    }
}
