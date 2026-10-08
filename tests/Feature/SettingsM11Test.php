<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationSetting;
use App\Models\Permission;
use App\Models\ReadinessStep;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M11 الإعدادات — 11 مجموعة (S01–S11) + الجاهزية S12 مع قواعد الاعتماد والصلاحيات. */
class SettingsM11Test extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function orgSettingsGroup(): int
    {
        return $this->superAdmin()->organization_id;
    }

    private function screenOnlyUser(): User
    {
        $orgId = $this->orgSettingsGroup();

        $role = Role::firstOrCreate(
            ['key' => 'viewer-m11', 'organization_id' => $orgId],
            ['name' => 'مطّلع إعدادات', 'description' => 'عرض الإعدادات فقط.', 'is_system' => false]
        );
        $role->permissions()->sync([Permission::where('key', 'm11.screen')->firstOrFail()->id]);

        $user = User::factory()->create(['organization_id' => $orgId, 'is_active' => true]);
        RoleUser::create([
            'user_id' => $user->id,
            'organization_id' => $orgId,
            'role_id' => $role->id,
            'branch_scope' => null,
        ]);

        return $user;
    }

    private function otherOrgMember(string $tag = 'x'): User
    {
        $otherOrg = Organization::create([
            'name' => 'مؤسسة أخرى',
            'slug' => 'other-org-'.$tag.'-'.str()->random(6),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $user = User::factory()->create([
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        RoleUser::create([
            'user_id' => $user->id,
            'organization_id' => $otherOrg->id,
            'role_id' => Role::where('key', 'super-admin')->value('id'),
            'branch_scope' => null,
        ]);

        return $user;
    }

    /* ------------------------------------------------------------------ */
    /* الفهرس والتبويبات */
    /* ------------------------------------------------------------------ */

    public function test_guests_are_redirected_to_login_on_settings(): void
    {
        $this->get('/settings')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_settings_with_all_tabs(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('M11', false)
            // شريط التبويب صار شريط لوحة التصميم المركزي (settings._tabbar، 13 تبويباً).
            ->assertSee(__('settings_tabs.org'))
            ->assertSee(__('settings_tabs.leads'))
            ->assertSee(__('settings_tabs.enrollment'))
            ->assertSee(__('settings_tabs.data'))
            ->assertSee(__('settings_tabs.security'))
            ->assertSee(__('settings_tabs.readiness'));
    }

    public function test_unknown_tab_falls_back_to_general(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('settings.index', ['tab' => 'zzz']))
            ->assertOk()
            ->assertSee(\App\Services\SettingService::fieldLabel('s01', 'org_locale'));
    }

    public function test_numbers_tab_shows_rule_hint(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('settings.index', ['tab' => 's03']))
            ->assertOk()
            ->assertSee(__('messages.settings.number_rule_hint'))
            ->assertSee(\App\Services\SettingService::fieldLabel('s03', 'lead_hold_max_hours'));
    }

    public function test_readiness_tab_renders_never_empty_checklist(): void
    {
        // لوحة التصميم ص 79: «جاهزية التشغيل» صفحة مستقلة؛ التبويب القديم يحوّل إليها، ومهام S12 فيها.
        $this->actingAs($this->superAdmin())
            ->get(route('settings.index', ['tab' => 'readiness']))
            ->assertRedirect(route('settings.readiness.index'));

        $this->get(route('settings.readiness.index'))
            ->assertOk()
            ->assertSee(__('messages.settings.categories.technical'))
            ->assertSee(__('messages.settings.categories.accreditation'))
            ->assertSee(__('messages.settings.categories.operations'))
            ->assertSee('R01')
            ->assertSee('R10');
    }

    public function test_seeded_custom_values_are_shown(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('settings.index', ['tab' => 's01']))
            ->assertOk()
            ->assertSee('06:30-14:30');
    }

    public function test_screen_only_user_cannot_write_settings(): void
    {
        $user = $this->screenOnlyUser();

        $this->actingAs($user)
            ->get(route('settings.index', ['tab' => 's03']))
            ->assertOk()
            ->assertSee(__('messages.settings.view_only_hint'));

        $this->actingAs($user)
            ->patch(route('settings.update', 's03'), ['lead_hold_max_hours' => 123])
            ->assertForbidden();
    }

    public function test_currency_select_includes_egyptian_pound(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('settings.index', ['tab' => 's01']))
            ->assertOk()
            ->assertSee('EGP')
            ->assertSee('الجنيه المصري');
    }

    /* ------------------------------------------------------------------ */
    /* حفظ المجموعات */
    /* ------------------------------------------------------------------ */

    public function test_group_can_be_saved_with_audit(): void
    {
        $orgId = $this->orgSettingsGroup();

        $this->actingAs($this->superAdmin())
            ->patch(route('settings.update', 's03'), [
                'lead_hold_max_hours' => 600,
                'first_response_hours' => 3,
                'reminder_hours' => 24,
                'cancel_hours' => 2,
                'visit_request_days' => 30,
                'idle_days_merge' => 30,
                'dedupe_merge_on_contact' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('organization_settings', [
            'organization_id' => $orgId,
            'key' => 'lead_hold_max_hours',
            'group' => 's03',
        ]);
        $this->assertSame(600, OrganizationSetting::where('organization_id', $orgId)->where('key', 'lead_hold_max_hours')->first()->value);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.updated',
            'module' => 'M11',
        ]);
    }

    public function test_toggle_group_saves_false_on_unchecked(): void
    {
        $orgId = $this->orgSettingsGroup();

        $this->actingAs($this->superAdmin())
            ->patch(route('settings.update', 's02'), [
                'channel_whatsapp' => 1,
                'channel_sms' => 1,
                'channel_email' => 1,
                'channel_inapp' => 0,
                'quiet_hours_start' => '22:00',
                'quiet_hours_end' => '07:00',
                'daily_digest' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertFalse((bool) OrganizationSetting::where('organization_id', $orgId)->where('key', 'channel_inapp')->first()->value);
        $this->assertFalse((bool) OrganizationSetting::where('organization_id', $orgId)->where('key', 'daily_digest')->first()->value);
    }

    public function test_documents_group_saves_json_selection(): void
    {
        $orgId = $this->orgSettingsGroup();

        $this->actingAs($this->superAdmin())
            ->patch(route('settings.update', 's04'), [
                'docs_required' => ['id_copy', 'photo', '__none__'],
                'docs_optional' => ['consent', '__none__'],
                'interview_decision_required' => 1,
                'guardianship_proxy_allowed' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $required = OrganizationSetting::where('organization_id', $orgId)->where('key', 'docs_required')->first()->value;
        $this->assertSame(['id_copy', 'photo'], $required);
        $this->assertSame(['consent'], OrganizationSetting::where('organization_id', $orgId)->where('key', 'docs_optional')->first()->value);
    }

    public function test_a_select_outside_its_options_is_rejected_not_stored(): void
    {
        // 'select' كان ينزل إلى cast حرّ بلا تحقق من options: الواجهة
        // تعرض قائمة مغلقة والقبول مفتوح، فيُخزَّن org_timezone = 'FOO'
        // ولا تستطيع الشاشة عرضه أبداً. الآن خطأ حقل، بلا صفّ مخزّن.
        $orgId = $this->orgSettingsGroup();

        $this->actingAs($this->superAdmin())
            ->patch(route('settings.update', 's01'), [
                'org_locale' => 'ar',
                'org_timezone' => 'Mars/Olympus',
                'week_start' => 'sun',
                'currency' => 'EGP',
                'date_format' => 'Y-m-d',
                'admin_contact_phone' => null,
                'working_hours' => '07:00-15:00',
            ])
            ->assertSessionHasErrors();

        $this->assertFalse(
            OrganizationSetting::where('organization_id', $orgId)->where('key', 'org_timezone')->exists(),
            'قيمة select غير مقبولة خُزِّنت رغم رفض النموذج.',
        );
    }

    public function test_an_unsupported_currency_is_rejected(): void
    {
        // config currencies ثماني عملات؛ USD ليست منها. كان يُحفظ أي
        // نص، فيضيع اختيار العملة على_everything يعتمد عليها.
        $this->actingAs($this->superAdmin())
            ->patch(route('settings.update', 's01'), [
                'org_locale' => 'ar',
                'org_timezone' => 'Asia/Riyadh',
                'week_start' => 'sun',
                'currency' => 'USD',
                'date_format' => 'Y-m-d',
                'admin_contact_phone' => null,
                'working_hours' => '07:00-15:00',
            ])
            ->assertSessionHasErrors('currency');
    }

    public function test_every_supported_option_is_accepted(): void
    {
        // الإغلاق لا يعني رفض كل شيء: كل خيار معلن يجب أن يُقبل.
        foreach (['Asia/Riyadh', 'Asia/Dubai', 'Asia/Baghdad', 'UTC'] as $timezone) {
            $this->actingAs($this->superAdmin())
                ->patch(route('settings.update', 's01'), [
                    'org_locale' => 'ar',
                    'org_timezone' => $timezone,
                    'week_start' => 'sun',
                    'currency' => 'EGP',
                    'date_format' => 'Y-m-d',
                    'admin_contact_phone' => null,
                    'working_hours' => '07:00-15:00',
                ])
                ->assertSessionHasNoErrors();

            $this->assertSame($timezone, (new SettingService)->get(
                Organization::find($this->orgSettingsGroup()),
                'org_timezone',
            ));
        }
    }

    public function test_a_text_field_still_accepts_free_text(): void
    {
        // الإغلاق خاص بـselect فقط: date_format نصّ حرّ، وإغلاقه
        // يجعل الحقل معطلاً كأول مربّع.
        $orgId = $this->orgSettingsGroup();

        $this->actingAs($this->superAdmin())
            ->patch(route('settings.update', 's01'), [
                'org_locale' => 'ar',
                'org_timezone' => 'UTC',
                'week_start' => 'sun',
                'currency' => 'EGP',
                'date_format' => 'd/m/Y H:i',
                'admin_contact_phone' => '0500000000',
                'working_hours' => '08:00-16:00',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            'd/m/Y H:i',
            OrganizationSetting::where('organization_id', $orgId)->where('key', 'date_format')->first()->value,
        );
    }

    public function test_empty_number_normalizes_to_null(): void
    {
        $orgId = $this->orgSettingsGroup();

        $this->actingAs($this->superAdmin())
            ->patch(route('settings.update', 's11'), [
                'password_min_length' => 8,
                'password_expiry_days' => '',
                'two_factor_required' => 0,
                'session_timeout_min' => 30,
                'login_alerts' => 1,
                'ip_lockout_attempts' => 5,
            ])
            ->assertRedirect();

        $this->assertNull(OrganizationSetting::where('organization_id', $orgId)->where('key', 'password_expiry_days')->first()->value);
    }

    public function test_unknown_group_is_rejected(): void
    {
        $this->actingAs($this->superAdmin())
            ->patch(route('settings.update', 'zzz'), ['x' => 1])
            ->assertRedirect()
            ->assertSessionHasErrors('settings_form');
    }

    /* ------------------------------------------------------------------ */
    /* الجاهزية S12 */
    /* ------------------------------------------------------------------ */

    public function test_readiness_step_can_be_started_done_and_reopened(): void
    {
        $orgId = $this->orgSettingsGroup();
        $step = ReadinessStep::where('organization_id', $orgId)->where('code', 'R05')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('settings.readiness', $step), ['action' => 'done'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('readiness_steps', ['id' => $step->id, 'status' => 'done']);
        $this->assertNotNull($step->fresh()->done_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.readiness_updated',
            'module' => 'M11',
        ]);

        $this->actingAs($this->superAdmin())
            ->post(route('settings.readiness', $step), ['action' => 'reopen'])
            ->assertRedirect();

        $this->assertDatabaseHas('readiness_steps', ['id' => $step->id, 'status' => 'pending']);
        $this->assertNull($step->fresh()->done_at);
    }

    public function test_readiness_step_can_be_started_then_completed(): void
    {
        $orgId = $this->orgSettingsGroup();
        $step = ReadinessStep::where('organization_id', $orgId)->where('code', 'R02')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('settings.readiness', $step), ['action' => 'start'])
            ->assertRedirect();

        $this->assertDatabaseHas('readiness_steps', ['id' => $step->id, 'status' => 'in_progress']);
    }

    public function test_screen_only_user_cannot_toggle_readiness(): void
    {
        $step = ReadinessStep::where('organization_id', $this->orgSettingsGroup())->where('code', 'R03')->firstOrFail();

        $this->actingAs($this->screenOnlyUser())
            ->post(route('settings.readiness', $step), ['action' => 'done'])
            ->assertForbidden();
    }

    public function test_other_org_cannot_toggle_readiness_step(): void
    {
        $step = ReadinessStep::where('organization_id', $this->orgSettingsGroup())->where('code', 'R04')->firstOrFail();

        $this->actingAs($this->otherOrgMember('z1'))
            ->post(route('settings.readiness', $step), ['action' => 'done'])
            ->assertRedirect()
            ->assertSessionHasErrors('readiness_form');

        $this->assertDatabaseHas('readiness_steps', ['id' => $step->id, 'status' => 'in_progress']);
    }

    public function test_other_org_settings_save_does_not_touch_source_org(): void
    {
        $sourceOrg = $this->orgSettingsGroup();

        $this->actingAs($this->otherOrgMember('z2'))
            ->patch(route('settings.update', 's01'), [
                'org_locale' => 'en',
                'org_timezone' => 'UTC',
                'week_start' => 'mon',
                'currency' => 'SAR',
                'date_format' => 'd/m/Y',
                'admin_contact_phone' => '000',
                'working_hours' => '09:00-17:00',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame(
            'EGP',
            OrganizationSetting::where('organization_id', $sourceOrg)->where('key', 'currency')->first()?->value ?? (new SettingService)->default('currency')
        );
    }

    public function test_settings_audit_appears_in_team_audit(): void
    {
        $orgId = $this->orgSettingsGroup();

        $this->actingAs($this->superAdmin())
            ->patch(route('settings.update', 's01'), [
                'org_locale' => 'ar',
                'org_timezone' => 'Asia/Riyadh',
                'week_start' => 'sun',
                'currency' => 'SAR',
                'date_format' => 'Y-m-d',
                'admin_contact_phone' => '0500000000',
                'working_hours' => '07:00-15:00',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.updated',
            'module' => 'M11',
            'organization_id' => $orgId,
        ]);

        $this->assertSame(1, AuditLog::where('action', 'settings.updated')->where('module', 'M11')->where('organization_id', $orgId)->count());
    }
}
