<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelAccessTest extends TestCase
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

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/applications')->assertRedirect('/login');
    }

    public function test_super_admin_can_access_every_module(): void
    {
        $routes = [
            'dashboard', 'leads.index', 'visits.index', 'applications.index',
            'seats.index', 'communications.index', 'organization.index',
            'campaigns.index', 'reports.index', 'team.index',
            'subscription.index', 'settings.index',
        ];

        foreach ($routes as $route) {
            $this->actingAs($this->superAdmin())
                ->get(route($route))
                ->assertOk();
        }
    }

    public function test_limited_user_can_access_granted_module(): void
    {
        $this->actingAs($this->limitedUser())
            ->get(route('applications.index'))
            ->assertOk();
    }

    public function test_limited_user_sees_permission_denied_on_admin_modules(): void
    {
        foreach (['team.index', 'settings.index', 'reports.index'] as $route) {
            $this->actingAs($this->limitedUser())
                ->get(route($route))
                ->assertStatus(403);
        }
    }

    public function test_limited_user_cannot_open_links_outside_scope(): void
    {
        $this->actingAs($this->limitedUser())
            ->get(route('applications.index'))
            ->assertOk();

        $this->actingAs($this->limitedUser())
            ->get(route('organization.index'))
            ->assertStatus(403);
    }

    public function test_dashboard_renders_panel_navigation(): void
    {
        $this->actingAs($this->superAdmin())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee(config('schoolfinder.brand.name_ar'));
    }

    public function test_module_placeholder_renders_module_code(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('M02', false);
    }
}