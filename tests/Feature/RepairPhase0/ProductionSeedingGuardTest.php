<?php

namespace Tests\Feature\RepairPhase0;

use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Repair Phase 0 — DEP-09: no demo data in production; explicit app:bootstrap instead. */
class ProductionSeedingGuardTest extends TestCase
{
    /**
     * The shared test database is seeded with demo data by the first test of the run,
     * so these tests use their own fresh, empty in-memory connection.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.phase0' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'phase0',
        ]);
        DB::purge('phase0');
        $this->artisan('migrate', ['--database' => 'phase0', '--force' => true])->assertSuccessful();
    }

    private function asProduction(): void
    {
        $this->app['env'] = 'production';
        config(['app.env' => 'production']);
    }

    public function test_db_seed_in_production_seeds_roles_only_and_no_demo_data(): void
    {
        $this->asProduction();

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertNotNull(Role::where('key', 'super-admin')->value('id'), 'reference roles are seeded');
        $this->assertSame(0, Organization::count(), 'no demo organization');
        $this->assertSame(0, User::count(), 'no demo accounts');
    }

    public function test_demo_seeder_called_directly_refuses_in_production(): void
    {
        $this->asProduction();

        $this->expectException(\RuntimeException::class);
        (new DemoDataSeeder)->run();
    }

    public function test_db_seed_outside_production_still_creates_demo_data(): void
    {
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertTrue(Organization::where('slug', 'sf-school-finder')->exists());
    }

    public function test_app_bootstrap_creates_one_org_and_super_admin_without_demo_data(): void
    {
        $this->asProduction();

        $this->artisan('app:bootstrap', [
            '--org-name' => 'Example School',
            '--org-slug' => 'example-school',
            '--admin-name' => 'First Admin',
            '--admin-email' => 'Owner@Example.test',
            '--force' => true,
        ])
            ->expectsQuestion('Administrator password (input hidden)', 'a-Strong-pass-123')
            ->expectsQuestion('Repeat the password', 'a-Strong-pass-123')
            ->doesntExpectOutputToContain('a-Strong-pass-123')
            ->assertSuccessful();

        $this->assertSame(1, Organization::count());
        $this->assertSame(1, User::count());
        $admin = User::where('email', 'owner@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('a-Strong-pass-123', $admin->password));
        $this->assertNotNull($admin->email_verified_at);
        $this->assertSame(
            Role::where('key', 'super-admin')->value('id'),
            RoleUser::where('user_id', $admin->id)->value('role_id'),
        );
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.bootstrap']);
    }

    public function test_app_bootstrap_rejects_mismatched_or_weak_passwords_and_duplicates(): void
    {
        $args = ['--org-name' => 'X', '--org-slug' => 'x-school', '--admin-name' => 'A', '--admin-email' => 'a@example.test'];

        $this->artisan('app:bootstrap', $args)
            ->expectsQuestion('Administrator password (input hidden)', 'a-Strong-pass-123')
            ->expectsQuestion('Repeat the password', 'different-pass-123')
            ->assertFailed();

        $this->artisan('app:bootstrap', $args)
            ->expectsQuestion('Administrator password (input hidden)', 'short')
            ->expectsQuestion('Repeat the password', 'short')
            ->assertFailed();

        $this->assertSame(0, User::count());

        $this->artisan('app:bootstrap', $args)
            ->expectsQuestion('Administrator password (input hidden)', 'a-Strong-pass-123')
            ->expectsQuestion('Repeat the password', 'a-Strong-pass-123')
            ->assertSuccessful();

        // Re-running cannot overwrite the existing organization or administrator.
        $this->artisan('app:bootstrap', $args)
            ->expectsQuestion('Administrator password (input hidden)', 'other-Strong-pass-1')
            ->expectsQuestion('Repeat the password', 'other-Strong-pass-1')
            ->assertFailed();

        $this->assertTrue(Hash::check('a-Strong-pass-123', User::where('email', 'a@example.test')->value('password')));
    }

    public function test_app_bootstrap_requires_confirmation_in_production(): void
    {
        $this->asProduction();

        $this->artisan('app:bootstrap', ['--org-name' => 'X', '--org-slug' => 'x', '--admin-name' => 'A', '--admin-email' => 'a@example.test'])
            ->expectsConfirmation('Are you sure you want to run this command?', 'no')
            ->assertFailed();

        $this->assertSame(0, Organization::count());
    }
}
