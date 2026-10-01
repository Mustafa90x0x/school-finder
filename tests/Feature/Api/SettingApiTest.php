<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\OrganizationSetting;
use App\Models\ReadinessStep;
use App\Services\SettingService;

/**
 * M11 — الإعدادات.
 *
 * ثلاث قواعد تُختبر هنا لأنها ما يُكسَر أولاً عند واجهة برمجية:
 * الاستبدال الكامل، واستقلال الصلاحية عن مستوى الموديول، وعزل
 * المؤسسة. بقيت خيوط الاختبارات أدناه مثبّتة عمداً.
 */
class SettingApiTest extends ApiTestCase
{
    private function service(): SettingService
    {
        return new SettingService;
    }

    /**
     * خطوة جاهزية قابلة للتغيير: بذور العرض تضع R01 في حالة done،
     * فاختيار "أولى خطوة" يجعل اختبار إعادة الفتح يبدأ من حالة
     * لا يستطيع بلوغها.
     */
    private function step(?int $orgId = null): ReadinessStep
    {
        $query = ReadinessStep::query();

        if ($orgId !== null) {
            $query->where('organization_id', $orgId);
        }

        return $query->where('status', '!=', 'done')->orderBy('id')->firstOrFail();
    }

    /**
     * إعدادات مؤسسة مولودة بلا صف واحد.
     *
     * بذور العرض تكتب s03/s06/s10/s11 بقيم مغايرة لافتراضياتها،
     * فحساب changed_count على مجموعة سليمة غير ممكن إلا بمحوها.
     */
    private function pristineSettings(): void
    {
        OrganizationSetting::where('organization_id', $this->primaryOrg()->id)->delete();
    }

    /* ------------------------------------------------------------------ */
    /* القراءة */
    /* ------------------------------------------------------------------ */

    public function test_it_requires_a_token(): void
    {
        $this->getJson('/api/v1/settings')->assertStatus(401);
    }

    public function test_it_exposes_the_eleven_groups_plus_readiness(): void
    {
        $this->getJson('/api/v1/settings/groups', $this->admin())
            ->assertOk()
            ->assertJsonCount(11, 'data.groups')
            ->assertJsonPath('data.readiness.actions', ['start', 'done', 'reopen']);
    }

    public function test_group_keys_are_exactly_s01_through_s11(): void
    {
        $keys = $this->getJson('/api/v1/settings/groups', $this->admin())
            ->assertOk()
            ->json('data.groups.*.key');

        // لا نثبّت إلا التسلسل: لو أضاف الموديول مجموعة S12
        // لاحقاً فالاختبار يفشل بلا سبب، ولو نزلت مجموعة ناقصة
        // فهو خطأ حقيقي. الترتيب مقصود: schema() مرتّبة.
        $this->assertSame(
            array_map(fn (int $n) => 's'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), range(1, 11)),
            $keys,
        );
    }

    public function test_the_schema_describes_field_types_and_defaults(): void
    {
        $groups = $this->getJson('/api/v1/settings/groups', $this->admin())
            ->assertOk()
            ->json('data.groups');

        $s01 = collect($groups)->firstWhere('key', 's01');
        $locale = collect($s01['fields'])->firstWhere('key', 'org_locale');

        $this->assertSame('select', $locale['type']);
        $this->assertSame('ar', $locale['default']);
        // الخيارات تُرجع قيمةً وتسمية، لا خاماً: عميل بلا واجهة
        // عربية لا يستطيع عرض "ar" للمستخدم.
        $this->assertSame(['ar', 'en'], array_column($locale['options'], 'value'));
        $this->assertNotSame('ar', $locale['options'][0]['label']);

        // التسمية تُترجم، والقيمة لا تُختلق.
        $this->assertIsString($s01['title']);
        $this->assertStringNotContainsString('messages.', $s01['title']);
    }

    public function test_select_options_without_translations_fall_back_to_their_value(): void
    {
        $groups = $this->getJson('/api/v1/settings/groups', $this->admin())
            ->assertOk()
            ->json('data.groups');

        $s01 = collect($groups)->firstWhere('key', 's01');
        $timezone = collect($s01['fields'])->firstWhere('key', 'org_timezone');

        // مناطق الوقت بلا تسميات في messages.options؛ الاختيار
        // الصحيح هو القيمة نفسها لا مفتاح ترجمة ظاهر للمستخدم.
        $this->assertContains('Asia/Riyadh', array_column($timezone['options'], 'value'));
        foreach ($timezone['options'] as $option) {
            $this->assertStringNotContainsString('messages.', $option['label']);
        }
    }

    public function test_json_and_number_fields_carry_their_defaults(): void
    {
        $groups = $this->getJson('/api/v1/settings/groups', $this->admin())
            ->assertOk()
            ->json('data.groups');

        $docs = collect(collect($groups)->firstWhere('key', 's04')['fields'])
            ->firstWhere('key', 'docs_required');
        $this->assertSame('json', $docs['type']);
        $this->assertSame(['id_copy', 'birth_cert', 'transcript', 'photo'], $docs['default']);

        $hold = collect(collect($groups)->firstWhere('key', 's06')['fields'])
            ->firstWhere('key', 'seat_hold_days');
        $this->assertSame('number', $hold['type']);
        // 30 لا 3: الافتراض يطابق config('schoolfinder.admissions.
        // reservation_duration') لأن هذا الإعداد صار مصدر المدة.
        $this->assertSame(30, $hold['default']);
    }

    public function test_it_returns_a_group_with_field_state_and_the_read_gate(): void
    {
        // s06 تحملها بذور العرض بقيمة 10 بدل الافتراضي 7، فمحوها
        // ضروري لاختبار "غير معدَّلة" على بيانات معروفة.
        $this->pristineSettings();

        $this->getJson('/api/v1/settings?group=s06', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.group', 's06')
            ->assertJsonPath('meta.group', 's06')
            ->assertJsonPath('meta.can_manage', true)
            ->assertJsonCount(5, 'data.fields')
            ->assertJsonPath('data.fields.0.key', 'seat_hold_days')
            ->assertJsonPath('data.fields.0.value', 30)
            ->assertJsonPath('data.fields.0.default', 30)
            ->assertJsonPath('data.fields.0.is_changed', false)
            ->assertJsonPath('data.changed_count', 0);
    }

    public function test_seeded_non_default_values_read_as_changed(): void
    {
        // الطرف المقابل للسابق: البذور كتبت 10 لافتراضي 7، فالحقل
        // معدَّل لا مفقود.
        $this->getJson('/api/v1/settings?group=s06', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.fields.4.key', 'late_payment_grace_days')
            ->assertJsonPath('data.fields.4.value', 10)
            ->assertJsonPath('data.fields.4.default', 7)
            ->assertJsonPath('data.fields.4.is_changed', true)
            ->assertJsonPath('data.changed_count', 1);
    }

    public function test_the_group_meta_lists_every_group_so_a_client_can_build_tabs(): void
    {
        $groups = $this->getJson('/api/v1/settings?group=s01', $this->admin())
            ->assertOk()
            ->json('meta.groups');

        $this->assertCount(11, $groups);
        $this->assertContains('s11', $groups);
        // 'readiness' ليس مجموعة، فوجوده هنا يجعل عميلاً يعرض
        // تبويباً يمرّره إلى ?group= فيرفضه.
        $this->assertNotContains('readiness', $groups);
    }

    public function test_an_unknown_group_filter_is_rejected(): void
    {
        // لا تهدأ إلى s01: العميل يطلب s99 ويدلّ على خطأ، فيردّ
        // الخطأ لا تبويباً آخر.
        $this->getJson('/api/v1/settings?group=s99', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_filter')
            ->assertJsonPath('errors.0.field', 'group');
    }

    public function test_readiness_is_not_a_setting_group_on_the_group_route(): void
    {
        // نفس السبب: 'readiness' معرّف لكنها ليست مجموعة، فلا
        // يُقرأ بها من ?group=.
        $this->getJson('/api/v1/settings?group=readiness', $this->admin())
            ->assertStatus(422);
    }

    /* ------------------------------------------------------------------ */
    /* الاستبدال الكامل */
    /* ------------------------------------------------------------------ */

    public function test_put_replaces_the_whole_group_and_audits_it(): void
    {
        $this->putJson('/api/v1/settings/s06', [
            'seat_hold_days' => 5,
            'seat_hold_auto_release' => false,
            'withdrawal_refund_mid' => 60,
            'withdrawal_refund_late' => 20,
            'late_payment_grace_days' => 3,
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.fields.0.value', 5)
            ->assertJsonPath('data.fields.0.is_changed', true)
            ->assertJsonPath('data.changed_count', 5)
            // العقد يقول استبدال، والجواب يقوله للعميل صراحةً.
            ->assertJsonPath('meta.replaced_whole_group', true);

        $this->assertSame(5, (int) OrganizationSetting::where('key', 'seat_hold_days')->value('value'));
        $this->assertFalse(
            (bool) OrganizationSetting::where('key', 'seat_hold_auto_release')->value('value'),
        );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.updated',
            'module' => 'M11',
            'organization_id' => $this->primaryOrg()->id,
        ]);
    }

    public function test_an_omitted_field_returns_to_its_default_not_to_its_previous_value(): void
    {
        $this->putJson('/api/v1/settings/s06', [
            'seat_hold_days' => 9,
        ], $this->admin())->assertOk();

        // هذا الفارق بين PUT و PATCH. الحقول الأربعة الأخرى لم
        // تُرسل، فأعادها updateGroup إلى افتراضها — ولهذا PUT هو
        // الأسلوب الصحيح لهذا السلوك لا PATCH.
        $this->assertSame(9, (int) OrganizationSetting::where('key', 'seat_hold_days')->value('value'));
        $this->assertSame(50, (int) OrganizationSetting::where('key', 'withdrawal_refund_mid')->value('value'));
        $this->assertSame(7, (int) OrganizationSetting::where('key', 'late_payment_grace_days')->value('value'));
    }

    public function test_a_replacement_is_reflected_on_the_next_read(): void
    {
        $this->putJson('/api/v1/settings/s03', ['first_response_hours' => 12], $this->admin())
            ->assertOk();

        $this->getJson('/api/v1/settings?group=s03', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.changed_count', 1);
    }

    public function test_toggles_arrive_as_booleans_not_truthy_strings(): void
    {
        $this->putJson('/api/v1/settings/s11', [
            'two_factor_required' => 1,
            'password_min_length' => '12',
        ], $this->admin())->assertOk();

        $this->getJson('/api/v1/settings?group=s11', $this->admin())
            ->assertOk()
            // "12" عدد لا نص: normalize ي cast لا يقارن.
            ->assertJsonPath('data.fields.0.key', 'password_min_length')
            ->assertJsonPath('data.fields.0.value', 12)
            // 1 قيمة truthy لا string: toggle cast إلى bool.
            ->assertJsonPath('data.fields.2.key', 'two_factor_required')
            ->assertJsonPath('data.fields.2.value', true);
    }

    public function test_document_lists_drop_empty_entries(): void
    {
        $this->putJson('/api/v1/settings/s04', [
            'docs_required' => ['id_copy', '', '__none__', 'photo'],
        ], $this->admin())->assertOk();

        $this->assertSame(
            ['id_copy', 'photo'],
            OrganizationSetting::where('key', 'docs_required')->value('value'),
        );
    }

    public function test_an_unknown_group_is_a_404_not_a_validation_error(): void
    {
        $this->putJson('/api/v1/settings/s99', ['x' => 1], $this->admin())
            ->assertStatus(404)
            ->assertJsonPath('errors.0.code', 'not_found')
            // تفاصيل المورد في meta لا داخل الخطأ: الغلاف يضعها
            // هناك، وهذا متّسق مع بقية أخطاء الـ API.
            ->assertJsonPath('meta.resource', 'settings_group');

        // و'readiness' ليست مجموعة رغم أنها معرّف قائم.
        $this->putJson('/api/v1/settings/readiness', ['x' => 1], $this->admin())
            ->assertStatus(404);
    }

    public function test_a_bad_group_write_creates_nothing(): void
    {
        $before = OrganizationSetting::count();

        $this->putJson('/api/v1/settings/s99', ['x' => 1], $this->admin())
            ->assertStatus(404);

        $this->assertSame($before, OrganizationSetting::count());
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحية: m11.screen للقراءة، m11.settings.manage للكتابة */
    /* ------------------------------------------------------------------ */

    public function test_a_screen_only_user_reads_but_cannot_write(): void
    {
        // نفس مؤسسة المدير: لولا ذلك لكان 403 ناتجاً عن المؤسسة
        // لا عن الصلاحية، فيمرّ الاختبار لسبب خاطئ.
        $headers = $this->tokenFor($this->userWithPermissions(
            [['module' => 'M11', 'key' => 'm11.screen']],
            $this->primaryOrg(),
        ));

        $this->getJson('/api/v1/settings?group=s01', $headers)
            ->assertOk()
            // ثمرة البوابة: يعرض القارئ النموذج مقروءاً ويعرف أنه
            // لا يملك الكتابة، بدل أن يكتشف الرفض بعد الضغط.
            ->assertJsonPath('meta.can_manage', false);

        $this->putJson('/api/v1/settings/s01', ['currency' => 'SAR'], $headers)
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'no_module_permission');

        $this->assertDatabaseMissing('organization_settings', ['key' => 'currency']);
    }

    public function test_the_manage_key_alone_is_not_enough_to_read_the_module(): void
    {
        // الاتجاه المعاكس. m11.settings.manage مستوى مستقل، ومن
        // يحمله بلا m11.screen لا يقرأ الموديول أصلاً.
        $headers = $this->tokenFor($this->userWithPermissions(
            [['module' => 'M11', 'key' => 'm11.settings.manage']],
            $this->primaryOrg(),
        ));

        $this->getJson('/api/v1/settings?group=s01', $headers)
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'no_screen_permission');
    }

    public function test_readiness_writes_need_the_manage_key_too(): void
    {
        $headers = $this->tokenFor($this->userWithPermissions(
            [['module' => 'M11', 'key' => 'm11.screen']],
            $this->primaryOrg(),
        ));

        $step = $this->step($this->primaryOrg()->id);

        $this->getJson('/api/v1/settings/readiness', $headers)->assertOk();

        $this->postJson('/api/v1/settings/readiness/'.$step->id, ['action' => 'done'], $headers)
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'no_module_permission');

        $this->assertNotSame('done', $step->fresh()->status);
    }

    public function test_the_group_schema_is_hidden_from_users_without_the_manage_key(): void
    {
        // المخطط يصف كل قواعد m11 كاملةً؛ كشفه لقارئ ليس تسريباً
        // ضرورياً.
        $headers = $this->tokenFor($this->userWithPermissions(
            [['module' => 'M11', 'key' => 'm11.screen']],
            $this->primaryOrg(),
        ));

        $this->getJson('/api/v1/settings/groups', $headers)
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'no_module_permission');
    }

    public function test_a_rival_module_grants_nothing_here(): void
    {
        $headers = $this->tokenFor($this->userWithPermissions(
            [['module' => 'M12', 'key' => 'm12.screen']],
            $this->primaryOrg(),
        ));

        $this->getJson('/api/v1/settings?group=s01', $headers)
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'no_screen_permission');
    }

    /* ------------------------------------------------------------------ */
    /* الجاهزية */
    /* ------------------------------------------------------------------ */

    public function test_readiness_reports_categories_totals_and_steps(): void
    {
        $response = $this->getJson('/api/v1/settings/readiness', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.can_manage', true)
            ->assertJsonPath('meta.actions', ['start', 'done', 'reopen'])
            ->assertJsonStructure([
                'data' => [
                    'categories' => ['technical', 'accreditation', 'operations'],
                    'done',
                    'total',
                    'progress',
                    'steps' => [['id', 'code', 'category', 'status', 'done_at']],
                ],
            ]);

        $data = $response->json('data');

        $this->assertGreaterThan(0, $data['total']);
        $this->assertSame($data['total'], array_sum(array_column($data['categories'], 'total')));
        $this->assertSame(count($data['steps']), $data['total']);
    }

    public function test_readiness_never_returns_an_empty_shape_for_an_org_with_no_steps(): void
    {
        $rival = $this->rivalTenant(['M11']);
        $headers = $this->tokenFor($rival['user']);

        // لا تُفرغ الشاشة: بنية كاملة بأصفار تشرح نفسها، لا قائمة
        // فارغة بلا سياق.
        $this->getJson('/api/v1/settings/readiness', $headers)
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.done', 0)
            ->assertJsonPath('data.progress', 0)
            ->assertJsonCount(0, 'data.steps')
            ->assertJsonPath('data.categories.technical.total', 0)
            ->assertJsonPath('data.categories.technical.progress', 0);
    }

    public function test_marking_a_step_done_stamps_done_at_and_audits(): void
    {
        $step = $this->step($this->primaryOrg()->id);
        $this->assertNotSame('done', $step->status);

        $this->postJson('/api/v1/settings/readiness/'.$step->id, ['action' => 'done'], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonStructure(['data' => ['id', 'code', 'status', 'done_at']]);

        $fresh = $step->fresh();
        $this->assertSame('done', $fresh->status);
        // done_at لا يُترك للعميل: هي أثر للحركة لا قيمة تُكتب.
        $this->assertNotNull($fresh->done_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.readiness_updated',
            'organization_id' => $this->primaryOrg()->id,
        ]);
    }

    public function test_the_three_readiness_moves_map_to_the_three_states(): void
    {
        $step = $this->step($this->primaryOrg()->id);
        $url = '/api/v1/settings/readiness/'.$step->id;

        $this->postJson($url, ['action' => 'start'], $this->admin())
            ->assertOk()->assertJsonPath('data.status', 'in_progress');

        $this->postJson($url, ['action' => 'done'], $this->admin())
            ->assertOk()->assertJsonPath('data.status', 'done');

        // إعادة الفتح تمسح الختم: done_at مع status=pending تناقض
        // يقرأه عميل كخطوة منجزة بلا تاريخ.
        $this->postJson($url, ['action' => 'reopen'], $this->admin())
            ->assertOk()->assertJsonPath('data.status', 'pending');

        $this->assertNull($step->fresh()->done_at);
    }

    public function test_action_defaults_to_done(): void
    {
        $step = $this->step($this->primaryOrg()->id);

        $this->postJson('/api/v1/settings/readiness/'.$step->id, [], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'done');
    }

    public function test_an_unknown_action_is_rejected(): void
    {
        $step = $this->step($this->primaryOrg()->id);

        $this->postJson('/api/v1/settings/readiness/'.$step->id, ['action' => 'delete'], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'action');

        $this->assertNotSame('done', $step->fresh()->status);
    }

    public function test_a_select_outside_its_options_is_rejected_over_the_api(): void
    {
        // نفس القاعدة على المسارين: الواجهة تعلن options مغلقة،
        // فلا يقبل الـAPI قيمة منها خارج القائمة.
        $this->putJson('/api/v1/settings/s01', [
            'org_locale' => 'ar',
            'org_timezone' => 'Mars/Olympus',
            'week_start' => 'sun',
            'currency' => 'EGP',
            'date_format' => 'Y-m-d',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'org_timezone');

        $this->assertDatabaseMissing('organization_settings', [
            'organization_id' => $this->primaryOrg()->id,
            'key' => 'org_timezone',
            'value' => 'Mars/Olympus',
        ]);
    }

    public function test_an_unsupported_currency_is_rejected_over_the_api(): void
    {
        // config currencies ثماني عملات؛ USD ليست منها. كان يُحفظ
        // نصّاً حرّاً، فيضيع اختيار العملة على كل من يعتمدها.
        $this->putJson('/api/v1/settings/s01', [
            'org_locale' => 'ar',
            'org_timezone' => 'Asia/Riyadh',
            'week_start' => 'sun',
            'currency' => 'USD',
            'date_format' => 'Y-m-d',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'currency');
    }

    public function test_a_rival_readiness_step_is_a_404_and_never_changes(): void
    {
        $rival = $this->rivalTenant(['M11']);
        $theirStep = ReadinessStep::create([
            'organization_id' => $rival['org']->id,
            'code' => 'RIVAL-1',
            'category' => 'technical',
            'title' => 'خطوة منافسة',
            'status' => 'pending',
            'sort' => 1,
        ]);

        $this->postJson('/api/v1/settings/readiness/'.$theirStep->id, ['action' => 'done'], $this->admin())
            ->assertStatus(404)
            ->assertJsonPath('errors.0.code', 'not_found');

        $this->assertSame('pending', $theirStep->fresh()->status);
    }

    public function test_a_missing_readiness_step_is_a_404(): void
    {
        $this->postJson('/api/v1/settings/readiness/999999', ['action' => 'done'], $this->admin())
            ->assertStatus(404)
            ->assertJsonPath('errors.0.code', 'not_found');
    }

    public function test_an_unchanged_state_writes_no_audit_row(): void
    {
        $step = $this->step($this->primaryOrg()->id);
        $url = '/api/v1/settings/readiness/'.$step->id;

        $this->postJson($url, ['action' => 'done'], $this->admin())->assertOk();
        $after = AuditLog::where('action', 'settings.readiness_updated')->count();

        // إعادة 'done' على خطوة منجزة لا تغيّر شيئاً، فسجل تدقيق
        // جديد فيها تدقيق على لا شيء.
        $this->postJson($url, ['action' => 'done'], $this->admin())->assertOk();

        $this->assertSame($after, AuditLog::where('action', 'settings.readiness_updated')->count());
    }

    /* ------------------------------------------------------------------ */
    /* العزل بين المؤسسات */
    /* ------------------------------------------------------------------ */

    public function test_settings_never_leak_across_organizations(): void
    {
        $rival = $this->rivalTenant(['M11']);

        $this->putJson('/api/v1/settings/s01', ['currency' => 'KWD'], $this->admin())->assertOk();

        $this->getJson('/api/v1/settings?group=s01', $this->tokenFor($rival['user']))
            ->assertOk()
            // قيمته الافتراضية لا قيمتنا: لا سرّية مموّهة بعزل
            // ناقص.
            ->assertJsonPath('data.fields.3.key', 'currency')
            ->assertJsonPath('data.fields.3.value', 'EGP')
            ->assertJsonPath('data.changed_count', 0);
    }

    public function test_a_rivals_replacement_leaves_our_rows_untouched(): void
    {
        $rival = $this->rivalTenant(['M11']);

        $this->putJson('/api/v1/settings/s01', ['currency' => 'SAR'], $this->admin())->assertOk();
        $this->putJson('/api/v1/settings/s01', ['currency' => 'KWD'], $this->tokenFor($rival['user']))->assertOk();

        $this->getJson('/api/v1/settings?group=s01', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.fields.3.value', 'SAR');
    }

    public function test_the_audit_log_names_the_acting_organization(): void
    {
        $rival = $this->rivalTenant(['M11']);

        $this->putJson('/api/v1/settings/s09', ['digest_weekly' => true], $this->tokenFor($rival['user']))
            ->assertOk();

        $log = AuditLog::where('action', 'settings.updated')->latest('id')->firstOrFail();

        $this->assertSame($rival['org']->id, (int) $log->organization_id);
        $this->assertSame($rival['user']->id, (int) $log->user_id);
    }

    /* ------------------------------------------------------------------ */
    /* شكل الاستجابة */
    /* ------------------------------------------------------------------ */

    public function test_every_settings_response_uses_the_shared_envelope(): void
    {
        $step = $this->step($this->primaryOrg()->id);
        $headers = $this->admin();

        $responses = [
            $this->getJson('/api/v1/settings?group=s01', $headers),
            $this->getJson('/api/v1/settings/groups', $headers),
            $this->getJson('/api/v1/settings/readiness', $headers),
            $this->putJson('/api/v1/settings/s01', ['currency' => 'SAR'], $headers),
            $this->postJson('/api/v1/settings/readiness/'.$step->id, ['action' => 'start'], $headers),
            // خطأ لا نجاح: الردّ يغلّف الخطأ بنفس البنية.
            $this->getJson('/api/v1/settings?group=s99', $headers),
        ];

        foreach ($responses as $response) {
            $body = $response->json();

            $this->assertArrayHasKey('data', $body);
            $this->assertArrayHasKey('meta', $body);

            // موضع 'errors' هو الفارق بين النجاح والفشل: الغلاف
            // لا يضع مفتاحاً فارغاً في النجاح. عميل يفحص
            // isset(body.errors) يميّز، وآخر يفحص body.errors.length
            // يقرأ من undefined.
            if ($response->getStatusCode() >= 400) {
                $this->assertArrayHasKey('errors', $body);
                $this->assertNull($body['data']);
                $this->assertIsString($body['errors'][0]['code']);
            } else {
                $this->assertArrayNotHasKey('errors', $body);
                $this->assertNotNull($body['data']);
            }
        }
    }

    public function test_settings_group_is_not_paginated(): void
    {
        // المجموعات إحدى عشرة مجموعة بحقول ثابتة، لا مجموعة سجلات:
        // ترقيمها بلا معنى، ومفاتيح pagination تُوهم عميلاً بوجود
        // صفحات.
        $this->getJson('/api/v1/settings?group=s01', $this->admin())
            ->assertOk()
            ->assertJsonMissingPath('meta.pagination');
    }
}
