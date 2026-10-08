<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Opportunity;
use App\Models\User;
use App\Support\ModuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * مطابقة الإطار والتنقل مع المرجع المعماري
 * («لوحة المؤسسة — ملف التسليم للمطوّر» + «School Finder — لوحة المؤسسة»).
 */
class ReferenceConformanceTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function limitedUser(): User
    {
        return User::where('email', env('SF_LIMITED_EMAIL', 'admissions@example.test'))->firstOrFail();
    }

    /* ---------------- القائمة الجانبية ---------------- */

    public function test_m12_sits_in_operations_right_after_m05(): void
    {
        $this->assertSame(
            ['M01', 'M02', 'M03', 'M04', 'M05', 'M12'],
            array_keys(ModuleCatalog::modulesByGroup('operations')),
        );
        $this->assertSame(['M06', 'M07', 'M08'], array_keys(ModuleCatalog::modulesByGroup('growth')));
        $this->assertSame(['M09', 'M10', 'M11'], array_keys(ModuleCatalog::modulesByGroup('administration')));
    }

    public function test_menu_is_fixed_and_shows_all_twelve_modules_even_without_permission(): void
    {
        $html = $this->actingAs($this->limitedUser())->get(route('dashboard'))->assertOk()->getContent();

        // لوحة التصميم (2026-10-07): M12 «التواصل والإشعارات» تُفتح من الإعدادات (M11 S07)،
        // فالقائمة أحد عشر بنداً؛ بقية الموديولات تبقى ظاهرة ولو بلا صلاحية.
        foreach (array_keys(ModuleCatalog::all()) as $code) {
            if ((ModuleCatalog::find($code)['nav'] ?? true) === false) {
                $this->assertStringNotContainsString('<span class="sf-nav-code" aria-hidden="true">'.$code.'</span>', $html);

                continue;
            }
            $this->assertStringContainsString(__('messages.module.'.$code), $html, "القائمة أسقطت {$code}");
            // رمز الموديول ظاهر لكنه aria-hidden حتى لا يُنطق ملتصقاً بالاسم.
            $this->assertStringContainsString('<span class="sf-nav-code" aria-hidden="true">'.$code.'</span>', $html);
        }
    }

    public function test_communications_highlights_settings_in_menu(): void
    {
        $html = $this->actingAs($this->superAdmin())->get(route('communications.index'))->assertOk()->getContent();

        $nav = substr($html, strpos($html, '<nav class="flex-1'));
        $nav = substr($nav, 0, strpos($nav, '</nav>'));
        $this->assertSame(1, substr_count($nav, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*<span class="truncate">'.preg_quote(__('messages.module.M11'), '/').'/u', $nav);
    }

    public function test_exactly_one_module_is_marked_current(): void
    {
        $html = $this->actingAs($this->superAdmin())->get(route('applications.index'))->assertOk()->getContent();

        $nav = substr($html, strpos($html, '<nav class="flex-1'));
        $nav = substr($nav, 0, strpos($nav, '</nav>'));
        $this->assertSame(1, substr_count($nav, 'aria-current="page"'));
    }

    /* ---------------- مسار التنقل ---------------- */

    public function test_breadcrumb_has_three_layers_root_module_screen(): void
    {
        $html = $this->actingAs($this->superAdmin())
            ->get(route('applications.index', ['tab' => 'decisions']))
            ->assertOk()
            ->getContent();

        $crumbs = substr($html, strpos($html, 'aria-label="'.__('messages.shell.breadcrumb').'"'));
        $crumbs = substr($crumbs, 0, strpos($crumbs, '</nav>'));

        $this->assertStringContainsString(__('messages.breadcrumb.dashboard'), $crumbs);
        $this->assertStringContainsString(__('messages.module.M04'), $crumbs);
        $this->assertStringContainsString(__('messages.applications.tabs.decisions'), $crumbs);
    }

    /* ---------------- تبويبات الموديولات ---------------- */

    public function test_module_tabs_follow_the_reference(): void
    {
        $expect = [
            // Phase 2 (PDF ص 2–7): شريط M02 = نظرة عامة · العملاء المحتملون · الاستفسارات · المتابعة والمهام · المصادر والحملات.
            // «لوحة المراحل» باقية برابطها (?tab=stages) خارج الشريط — docs/PHASE_2_M02_IMPLEMENTATION.md §5.
            'leads.index' => ['overview', 'all', 'inquiries', 'followups', 'campaigns'],
            'visits.index' => ['calendar', 'list', 'availability'],
            'applications.index' => ['all', 'documents', 'interviews', 'decisions', 'enrolled'],
            'seats.index' => ['capacity', 'reservations', 'fees', 'discounts'],
        ];

        $sections = ['leads.index' => 'leads', 'visits.index' => 'visits', 'applications.index' => 'applications', 'seats.index' => 'seats'];

        foreach ($expect as $route => $keys) {
            $html = $this->actingAs($this->superAdmin())->get(route($route))->assertOk()->getContent();
            $tablist = substr($html, strpos($html, 'role="tablist"'));
            $tablist = substr($tablist, 0, strpos($tablist, '</div>'));

            $labels = array_map(fn ($k) => __('messages.'.$sections[$route].'.tabs.'.$k), $keys);
            $offset = 0;
            foreach ($labels as $label) {
                $pos = strpos($tablist, $label, $offset);
                $this->assertNotFalse($pos, "{$route}: «{$label}» مفقود أو خارج الترتيب");
                $offset = $pos + strlen($label);
            }
            $this->assertSame(count($keys), substr_count($tablist, 'role="tab"'), "{$route}: عدد التبويبات");
        }
    }

    public function test_every_lead_and_visit_tab_renders(): void
    {
        $admin = $this->superAdmin();

        foreach (['overview', 'all', 'inquiries', 'followups', 'campaigns', 'stages', 'tasks'] as $tab) {
            $this->actingAs($admin)->get(route('leads.index', ['tab' => $tab]))->assertOk();
        }

        foreach (['calendar', 'list', 'availability', 'today', 'past'] as $tab) {
            $this->actingAs($admin)->get(route('visits.index', ['tab' => $tab]))->assertOk();
        }

        foreach (['capacity', 'reservations', 'fees', 'discounts', 'ledger'] as $tab) {
            $this->actingAs($admin)->get(route('seats.index', ['tab' => $tab]))->assertOk();
        }
    }

    public function test_campaign_results_in_m02_show_unattributed_and_point_to_m08(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('leads.index', ['tab' => 'campaigns']))
            ->assertOk()
            ->assertSee(config('schoolfinder.attribution.unattributed_label'))
            ->assertSee(route('reports.index', ['tab' => 'sources']), false);
    }

    public function test_reports_team_tab_and_saved_tab_disabled(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'team']))
            ->assertOk()
            ->assertSee(__('m08.team.dist'))
            ->assertSee(__('messages.reports.tabs.saved'))
            ->assertSee('aria-disabled="true"', false);
    }

    public function test_sources_report_states_model_window_and_version_together(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('reports.index', ['tab' => 'sources']))
            ->assertOk()
            ->assertSee(__('m08.sources.model'))
            ->assertSee(__('m08.sources.window'))
            ->assertSee(__('messages.reports.attribution.version'));
    }

    /* ---------------- ملف الطلب وملف العميل ---------------- */

    public function test_application_file_has_the_five_reference_tabs(): void
    {
        $application = Application::firstOrFail();

        $response = $this->actingAs($this->superAdmin())
            ->get(route('applications.show', ['application' => $application, 'tab' => 'activity']))
            ->assertOk();

        foreach (['overview', 'documents', 'evaluation', 'decision', 'activity'] as $key) {
            $response->assertSee(__('messages.applications.tabs_profile.'.$key));
        }

        // «interviews» القديم يُفتح على «التقييم والمقابلة».
        $this->actingAs($this->superAdmin())
            ->get(route('applications.show', ['application' => $application, 'tab' => 'interviews']))
            ->assertOk()
            // لوحة التصميم ص 18: تبويب «التقييم والمقابلة» بطاقات المكوّنات و«أثر الخطوتين».
            ->assertSee(__('m04.file.impact_title'));
    }

    public function test_starting_an_application_keeps_the_user_in_the_lead_file(): void
    {
        $branch = \App\Models\Branch::firstOrFail();
        $year = AcademicYear::where('is_current', true)->firstOrFail();
        $lead = Opportunity::create([
            'organization_id' => $branch->organization_id,
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'status' => 'new',
            'grade' => 'الأول الابتدائي',
            'first_name' => 'بقاء',
            'last_name' => 'في الملف',
            'phone' => '0500000001',
            'source' => 'other',
            'last_activity_at' => now(),
        ]);

        $this->actingAs($this->superAdmin())
            ->post(route('applications.store'), ['opportunity_id' => $lead->id, 'academic_year_id' => $year->id])
            ->assertRedirect(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']));
    }

    public function test_registration_lives_in_m04_not_m05(): void
    {
        $route = app('router')->getRoutes()->getByName('applications.register');

        $this->assertNotNull($route);
        $this->assertContains('module:M04', $route->gatherMiddleware());
        $this->assertNull(app('router')->getRoutes()->getByName('seats.register'));
    }
}
