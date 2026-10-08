<?php

namespace Tests\Feature\M11;

use App\Models\AcademicYear;
use App\Models\AdmissionFormField;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\DataRequest;
use App\Models\OrganizationSetting;
use App\Models\SettingVersion;
use App\Services\SettingsPageService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\ApiTestCase;

/** M11 — شاشات الإعدادات الإحدى عشرة (لوحة التصميم ص 62–75): العرض، الحفظ الجزئي، التعارض، الصلاحيات، النطاق. */
class SettingsPagesWebTest extends ApiTestCase
{
    private function viewer()
    {
        return $this->branchScopedUser([$this->branch()->id], ['m11.screen']);
    }

    private function scopedManager()
    {
        return $this->branchScopedUser([$this->branch()->id], ['m11.screen', 'm11.settings.manage', 'm02.screen', 'm02.record', 'm06.screen', 'm06.record']);
    }

    public function test_every_design_page_renders_with_the_central_tab_bar(): void
    {
        $this->actingAs($this->primaryAdmin());

        foreach (SettingsPageService::PAGES as $page) {
            $this->get(route('settings.index', ['tab' => $page]))
                ->assertOk()
                ->assertSee(__('settings_tabs.'.$page))
                ->assertSee('data-settings-page="'.$page.'"', false)
                ->assertSee(__('settings_tabs.readiness'));
        }
    }

    public function test_legacy_tabs_open_the_matching_design_page(): void
    {
        $this->actingAs($this->primaryAdmin());

        foreach (SettingsPageService::LEGACY_TABS as $legacy => $page) {
            $response = $this->get(route('settings.index', ['tab' => $legacy]))->assertOk();
            if ($page !== 'comms') {
                $response->assertSee('data-settings-page="'.$page.'"', false);
            }
        }

        // s02 (قنوات التواصل — تبويب M12) يبقى على نموذجه القديم القابل للتحرير.
        $this->get(route('settings.index', ['tab' => 's02']))->assertOk()->assertSee(__('messages.settings.save_group'));
        $this->get(route('settings.index', ['tab' => 'nope']))->assertOk()->assertSee('data-settings-page="org"', false);
    }

    public function test_bracketed_placeholders_render_until_adopted(): void
    {
        $this->actingAs($this->primaryAdmin());

        $this->get(route('settings.index', ['tab' => 'attribution']))
            ->assertSee('[النموذج المختار]')
            ->assertSee(__('m11.locked.needs_decision'));
        $this->get(route('settings.index', ['tab' => 'admissions']))
            ->assertSee('[قرار تشغيلي يُضبط صراحة]')
            ->assertSee('[صاحب صلاحية السياسة]');
        $this->get(route('settings.index', ['tab' => 'enrollment']))
            ->assertSee('[تحددها المؤسسة — لا سياسة مالية مفترضة]');
    }

    public function test_partial_page_save_writes_only_submitted_keys_with_audit(): void
    {
        $admin = $this->primaryAdmin();
        $orgId = $admin->organization_id;

        $this->actingAs($admin)
            ->patch(route('settings.pages.update', 'visits'), ['concurrent_capacity' => 3, 'max_advance_days' => 30, 'loaded_at' => now()->timestamp])
            ->assertRedirect(route('settings.index', ['tab' => 'visits']))
            ->assertSessionHas('sf_toast');

        $this->assertSame(3, OrganizationSetting::where('organization_id', $orgId)->where('key', 'concurrent_capacity')->value('value'));
        $this->assertSame('p_visits', OrganizationSetting::where('organization_id', $orgId)->where('key', 'concurrent_capacity')->value('group'));
        // مفتاح لم يُرسل لا يُعاد لافتراضه ولا يُنشأ.
        $this->assertFalse(OrganizationSetting::where('organization_id', $orgId)->where('key', 'appointment_gap_min')->exists());
        $this->assertTrue(AuditLog::where('action', 'settings.updated')->where('organization_id', $orgId)->exists());

        $this->get(route('settings.index', ['tab' => 'visits']))->assertSee('3 مواعيد لكل فرع');
    }

    public function test_legacy_keys_saved_from_a_page_keep_their_group_and_feed_existing_readers(): void
    {
        $admin = $this->primaryAdmin();
        $this->actingAs($admin)
            ->patch(route('settings.pages.update', 'org'), ['currency' => 'SAR', 'week_start' => 'mon', 'operating_name' => 'مدارس النخبة'])
            ->assertRedirect();

        $row = OrganizationSetting::where('organization_id', $admin->organization_id)->where('key', 'currency')->first();
        $this->assertSame('s01', $row->group);
        $this->assertSame('SAR', $row->value);
        $fields = collect($this->getJson('/api/v1/settings?group=s01', $this->admin())->assertOk()->json('data.fields'))->keyBy('key');
        $this->assertSame('SAR', $fields['currency']['value']);
        $this->get(route('settings.index', ['tab' => 'org']))->assertSee('مدارس النخبة');
    }

    public function test_page_save_validates_types_ranges_and_unknown_keys(): void
    {
        $this->actingAs($this->primaryAdmin());

        $this->patch(route('settings.pages.update', 'visits'), ['concurrent_capacity' => 999])->assertSessionHasErrors('concurrent_capacity');
        $this->patch(route('settings.pages.update', 'org'), ['currency' => 'XXX'])->assertSessionHasErrors('currency');
        $this->patch(route('settings.pages.update', 'org'), ['password_min_length' => 9])->assertSessionHasErrors('settings_form');
        $this->patch(route('settings.pages.update', 'security'), ['allowed_email_domains' => "school.edu\nnot a domain"])->assertSessionHasErrors('allowed_email_domains');
        // مفتاح مقفل بقرار معلق (لا حقل قابل للتحرير) يُرفض.
        $this->patch(route('settings.pages.update', 'security'), ['two_factor_required' => 1])->assertSessionHasErrors('settings_form');
        $this->patch(route('settings.pages.update', 'nope'), ['x' => 1])->assertNotFound();

        $this->assertFalse(OrganizationSetting::where('key', 'concurrent_capacity')->exists());
    }

    public function test_application_periods_accept_only_own_branches_and_ordered_dates(): void
    {
        $this->actingAs($this->primaryAdmin());
        $branch = $this->branch();

        $this->patch(route('settings.pages.update', 'admissions'), ['application_periods' => [$branch->id => ['from' => '2026-10-15', 'to' => '2026-08-01']]])
            ->assertSessionHasErrors('application_periods');

        $rival = $this->rivalTenant();
        $this->patch(route('settings.pages.update', 'admissions'), ['application_periods' => [$rival['branch']->id => ['from' => '2026-08-01', 'to' => '2026-10-15']]])
            ->assertSessionHasErrors('application_periods');

        $this->patch(route('settings.pages.update', 'admissions'), ['application_periods' => [$branch->id => ['from' => '2026-08-01', 'to' => '2026-10-15']]])
            ->assertSessionHasNoErrors();

        // تعديل السياسة يُنشئ إصداراً بتاريخ سريان.
        $version = SettingVersion::where('page', 'admissions')->latest('id')->firstOrFail();
        $this->assertSame(1, $version->version);
        $this->assertSame(['application_periods'], $version->changed_keys);
        $this->get(route('settings.index', ['tab' => 'admissions']))->assertSee($branch->name.': 1 أغسطس');
    }

    public function test_concurrent_edit_is_reported_as_conflict_not_overwritten(): void
    {
        $admin = $this->primaryAdmin();
        $orgId = $admin->organization_id;
        OrganizationSetting::updateOrCreate(['organization_id' => $orgId, 'key' => 'seat_hold_days'], ['group' => 's06', 'value' => 14]);
        $openedAt = now()->subMinutes(5)->timestamp;

        $this->actingAs($admin)
            ->patch(route('settings.pages.update', 'enrollment'), ['seat_hold_days' => 20, 'loaded_at' => $openedAt])
            ->assertRedirect()
            ->assertSessionHas('settings_conflict');

        $this->assertSame(14, OrganizationSetting::where('organization_id', $orgId)->where('key', 'seat_hold_days')->value('value'));

        $this->get(route('settings.index', ['tab' => 'enrollment']))->assertOk(); // يستهلك الجلسة

        // الاختيار الصريح «حفظ قيمتي» يكتب.
        $this->patch(route('settings.pages.update', 'enrollment'), ['seat_hold_days' => 20, 'force' => 1])->assertSessionHas('sf_toast');
        $this->assertSame(20, OrganizationSetting::where('organization_id', $orgId)->where('key', 'seat_hold_days')->value('value'));
    }

    public function test_conflict_banner_is_rendered(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->withSession(['settings_conflict' => ['conflicts' => ['seat_hold_days' => ['theirs' => 14, 'mine' => 20]], 'input' => ['seat_hold_days' => 20], 'row' => 'hold_days']])
            ->get(route('settings.index', ['tab' => 'enrollment']))
            ->assertSee(__('m11.states.conflict_badge'))
            ->assertSee(__('m11.states.keep_mine'));
    }

    public function test_view_only_user_sees_permission_state_and_cannot_write(): void
    {
        $viewer = $this->viewer();

        $this->actingAs($viewer)->get(route('settings.index', ['tab' => 'leads']))
            ->assertOk()
            ->assertSee(__('m11.perm.leads.0'))
            ->assertSee(__('m11.no_manage_reason'));

        // الأمان: لا عرض دون إذن الإدارة.
        $this->get(route('settings.index', ['tab' => 'security']))
            ->assertOk()
            ->assertSee(__('m11.perm.security.0'))
            ->assertDontSee(__('m11.security.sessions_title'));

        $this->patch(route('settings.pages.update', 'leads'), ['first_response_hours' => 3])->assertForbidden();
        $this->post(route('settings.admissions.fields.store'), ['name' => 'x', 'kind' => 'text'])->assertForbidden();
        $this->post(route('settings.structure.years.store'), [])->assertForbidden();
        $this->post(route('settings.data_requests.store'), [])->assertForbidden();
        $this->assertFalse(OrganizationSetting::where('key', 'first_response_hours')->where('value', 3)->exists());
    }

    public function test_user_without_settings_screen_is_denied(): void
    {
        $user = $this->branchScopedUser([$this->branch()->id], ['m02.screen']);
        $this->actingAs($user)->get(route('settings.index', ['tab' => 'org']))->assertForbidden();
    }

    /* ---------------- الفروع والهيكل ---------------- */

    public function test_structure_lists_branches_years_programs_and_edits_branch(): void
    {
        $admin = $this->primaryAdmin();
        $branch = $this->branch();

        $this->actingAs($admin)->get(route('settings.index', ['tab' => 'structure']))
            ->assertOk()->assertSee($branch->name)->assertSee($this->year()->name)->assertSee(__('m11.structure.kinds.year'));

        $this->patch(route('settings.structure.branches.update', $branch), [
            'name' => 'الفرع المعدل', 'code' => 'mainx', 'is_active' => 0,
        ])->assertSessionHasNoErrors();

        $branch->refresh();
        $this->assertSame('الفرع المعدل', $branch->name);
        $this->assertSame('MAINX', $branch->code);
        $this->assertFalse($branch->is_active);
        $this->assertTrue(AuditLog::where('action', 'settings.structure_updated')->exists());

        // رمز مكرر يُرفض.
        $other = Branch::where('organization_id', $admin->organization_id)->where('id', '!=', $branch->id)->firstOrFail();
        $this->patch(route('settings.structure.branches.update', $other), ['name' => 'x', 'code' => 'MAINX'])->assertSessionHasErrors('code');
    }

    public function test_structure_respects_branch_scope_and_tenancy(): void
    {
        $manager = $this->scopedManager();
        $other = Branch::where('organization_id', $this->primaryOrg()->id)->where('id', '!=', $this->branch()->id)->firstOrFail();

        $this->actingAs($manager)->patch(route('settings.structure.branches.update', $other), ['name' => 'x', 'code' => 'ZZ1'])
            ->assertSessionHasErrors('structure_form');
        $this->assertNotSame('x', $other->fresh()->name);

        // إضافة فرع أو عام تحتاج نطاق كل الفروع.
        $this->post(route('settings.structure.branches.store'), ['name' => 'جديد', 'code' => 'NEW1'])->assertSessionHasErrors('structure_form');

        $rival = $this->rivalTenant();
        $this->actingAs($this->primaryAdmin())
            ->patch(route('settings.structure.branches.update', $rival['branch']), ['name' => 'x', 'code' => 'R2'])
            ->assertNotFound();
    }

    public function test_academic_year_create_and_single_default(): void
    {
        $this->actingAs($this->primaryAdmin());

        $this->post(route('settings.structure.years.store'), [
            'name' => '2028 - 2029', 'code' => 'Y2028', 'starts_at' => '2028-09-01', 'ends_at' => '2029-06-30', 'is_current' => 1,
        ])->assertSessionHasNoErrors();

        $orgId = $this->primaryOrg()->id;
        $this->assertSame(1, AcademicYear::where('organization_id', $orgId)->where('is_current', true)->count());
        $this->assertTrue(AcademicYear::where('code', 'Y2028')->value('is_current'));

        $this->post(route('settings.structure.years.store'), ['name' => 'x', 'code' => 'Y2', 'starts_at' => '2029-09-01', 'ends_at' => '2028-06-30'])
            ->assertSessionHasErrors('ends_at');
    }

    public function test_branch_export_requires_export_permission_and_is_scoped(): void
    {
        $this->actingAs($this->primaryAdmin());
        $csv = $this->get(route('settings.structure.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString($this->branch()->code, $csv);
        $this->assertTrue(AuditLog::where('action', 'settings.branches_exported')->exists());

        $this->actingAs($this->viewer())->get(route('settings.structure.export'))->assertForbidden();
    }

    /* ---------------- حقول القبول الإضافية ---------------- */

    public function test_extra_admission_fields_crud_creates_policy_versions(): void
    {
        $this->actingAs($this->primaryAdmin());
        $branch = $this->branch();

        $this->post(route('settings.admissions.fields.store'), [
            'name' => 'جهة اتصال للطوارئ', 'kind' => 'phone', 'is_required' => 1, 'branch_id' => '', 'visible_to_guardian' => 1,
        ])->assertSessionHasNoErrors();
        $field = AdmissionFormField::firstOrFail();
        $this->assertTrue($field->is_required);
        $this->assertNull($field->branch_id);

        $this->patch(route('settings.admissions.fields.update', $field), ['kind' => 'email'])->assertSessionHasNoErrors();
        $this->patch(route('settings.admissions.fields.update', $field), ['branch_id' => $branch->id])->assertSessionHasNoErrors();
        $this->assertSame('email', $field->fresh()->kind);
        $this->assertSame($branch->id, $field->fresh()->branch_id);

        $this->patch(route('settings.admissions.fields.update', $field), ['kind' => 'nonsense'])->assertSessionHasErrors('kind');

        $this->get(route('settings.index', ['tab' => 'admissions']))->assertSee('جهة اتصال للطوارئ')->assertSee(__('m11.admissions.kind', ['v' => 'بريد']));

        $this->delete(route('settings.admissions.fields.destroy', $field))->assertRedirect();
        $this->assertSame(0, AdmissionFormField::count());
        $this->assertSame(4, SettingVersion::where('page', 'admissions')->max('version'));

        $rival = $this->rivalTenant();
        $theirs = AdmissionFormField::create(['organization_id' => $rival['org']->id, 'name' => 'x', 'kind' => 'text']);
        $this->patch(route('settings.admissions.fields.update', $theirs), ['kind' => 'date'])->assertNotFound();
        $this->delete(route('settings.admissions.fields.destroy', $theirs))->assertNotFound();
    }

    public function test_extra_fields_respect_cap(): void
    {
        config(['settings_pages.extra_fields_cap' => 1]);
        $this->actingAs($this->primaryAdmin());

        $this->post(route('settings.admissions.fields.store'), ['name' => 'a', 'kind' => 'text'])->assertSessionHasNoErrors();
        $this->post(route('settings.admissions.fields.store'), ['name' => 'b', 'kind' => 'text'])->assertSessionHasErrors('admission_field');
        $this->assertSame(1, AdmissionFormField::count());
    }

    /* ---------------- إدارة البيانات ---------------- */

    public function test_data_deletion_request_records_impact_and_review(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();

        $this->actingAs($admin)->post(route('settings.data_requests.store'), [
            'type' => 'deletion', 'lead_reference' => $lead->reference, 'reason' => 'طلب الأسرة حذف بياناتها',
        ])->assertSessionHasNoErrors();

        $request = DataRequest::firstOrFail();
        $this->assertSame('open', $request->status);
        $this->assertSame(1, $request->impact['opportunities']);
        $this->assertArrayHasKey('applications', $request->impact);

        $this->get(route('settings.index', ['tab' => 'data']))->assertSee($lead->reference)->assertSee(__('m11.data.impact_rows.linked'));

        $this->post(route('settings.data_requests.review', $request), ['action' => 'approve'])->assertSessionHasErrors('review_note');
        $this->post(route('settings.data_requests.review', $request), ['action' => 'resolve', 'review_note' => 'x'])->assertSessionHasErrors('data_request');
        $this->post(route('settings.data_requests.review', $request), ['action' => 'approve', 'review_note' => 'تمت المراجعة'])->assertSessionHasNoErrors();

        $this->assertSame('approved', $request->fresh()->status);
        // الاعتماد لا يحذف شيئاً: التنفيذ غير مفعّل.
        $this->assertNotNull($lead->fresh());
        $this->get(route('settings.index', ['tab' => 'data']))->assertSee(__('m11.data.execute'));
        $this->post(route('settings.data_requests.review', $request), ['action' => 'reject', 'review_note' => 'x'])->assertSessionHasErrors('data_request');
    }

    public function test_data_request_rejects_foreign_and_out_of_scope_leads(): void
    {
        $rival = $this->rivalTenant();
        $this->actingAs($this->primaryAdmin())->post(route('settings.data_requests.store'), [
            'type' => 'correction', 'lead_reference' => (string) $rival['opportunity']->id, 'reason' => 'x',
        ])->assertSessionHasErrors('opportunity_id');

        $other = Branch::where('organization_id', $this->primaryOrg()->id)->where('id', '!=', $this->branch()->id)->firstOrFail();
        $lead = $this->freshOpportunity(null, ['branch_id' => $other->id]);
        $this->actingAs($this->scopedManager())->post(route('settings.data_requests.store'), [
            'type' => 'correction', 'lead_reference' => $lead->reference, 'reason' => 'x',
        ])->assertSessionHasErrors('opportunity_id');

        $this->assertSame(0, DataRequest::count());
    }

    /* ---------------- الأمان والتكاملات ---------------- */

    public function test_sessions_list_and_terminate_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $admin = $this->primaryAdmin();
        DB::table('sessions')->insert([
            ['id' => str_repeat('a', 40), 'user_id' => $admin->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'Mozilla/5.0 (Windows) Chrome/120', 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => str_repeat('b', 40), 'user_id' => $admin->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Mozilla/5.0 (iPhone) Safari/600', 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => str_repeat('c', 40), 'user_id' => $this->viewer()->id, 'ip_address' => '10.0.0.3', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->timestamp],
        ]);

        $this->actingAs($admin)->get(route('settings.index', ['tab' => 'security']))
            ->assertOk()->assertSee('10.0.0.1')->assertSee('Chrome · Windows')->assertDontSee('10.0.0.3');

        $key = substr(hash('sha256', str_repeat('a', 40)), 0, 16);
        $this->post(route('settings.security.sessions.terminate'), ['session' => $key])->assertSessionHas('sf_toast');
        $this->assertFalse(DB::table('sessions')->where('id', str_repeat('a', 40))->exists());
        $this->assertTrue(DB::table('sessions')->where('id', str_repeat('b', 40))->exists());

        $this->post(route('settings.security.sessions.terminate'))->assertSessionHas('sf_toast');
        $this->assertFalse(DB::table('sessions')->where('id', str_repeat('b', 40))->exists());
        // جلسات مستخدم آخر لا تُمس.
        $this->assertTrue(DB::table('sessions')->where('id', str_repeat('c', 40))->exists());
        $this->assertTrue(AuditLog::where('action', 'security.sessions_terminated')->exists());
    }

    public function test_login_lockout_follows_adopted_setting(): void
    {
        $admin = $this->primaryAdmin();
        OrganizationSetting::updateOrCreate(['organization_id' => $admin->organization_id, 'key' => 'ip_lockout_attempts'], ['group' => 's11', 'value' => 2]);
        auth()->logout();
        // الوقت مُجمَّد: بدونه قد تمر ثانية بين المحاولات فتصير الرسالة «59 ثانية» (اختبار متقلب).
        $this->freezeSecond();

        $this->post('/login', ['email' => $admin->email, 'password' => 'wrong']);
        $this->post('/login', ['email' => $admin->email, 'password' => 'wrong']);
        $this->post('/login', ['email' => $admin->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => trans('auth.throttle', ['seconds' => 60, 'minutes' => 1])]);
    }

    public function test_integrations_state_is_honest(): void
    {
        config(['mail.default' => 'log']);
        $this->actingAs($this->primaryAdmin())->get(route('settings.index', ['tab' => 'integrations']))
            ->assertOk()
            ->assertSee(__('m11.integrations.names.school_sis'))
            ->assertSee(__('m11.integrations.status.not_connected'))
            ->assertSee(__('m11.integrations.reasons.mail_log_only'))
            ->assertDontSee('>'.__('m11.integrations.status.connected').'<', false);
    }
}
