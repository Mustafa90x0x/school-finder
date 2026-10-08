<?php

namespace Tests\Feature\RepairPhase0;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Repair Phase 0 — DEP-01, DEP-10, DEP-14 configuration checks. */
class DeploymentConfigTest extends TestCase
{
    use RefreshDatabase;

    /** Same shared, seeded test database as the rest of the suite (order-independent). */
    protected $seed = true;

    public function test_database_cache_store_has_its_tables_and_works(): void
    {
        $this->assertTrue(Schema::hasTable('cache'));
        $this->assertTrue(Schema::hasTable('cache_locks'));

        $store = Cache::store('database');
        $store->put('phase0-probe', 'ok', 60);
        $this->assertSame('ok', $store->get('phase0-probe'));

        $lock = $store->lock('phase0-lock', 10);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_login_page_and_failed_login_work_with_the_database_cache_store(): void
    {
        config(['cache.default' => 'database']);
        $this->app->forgetInstance(\Illuminate\Cache\RateLimiter::class);
        \Illuminate\Support\Facades\RateLimiter::clearResolvedInstances();

        $this->get('/login')->assertOk();
        // The login rate limiter writes to the cache; before DEP-01 this was a 500.
        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
        $this->assertGreaterThan(0, \Illuminate\Support\Facades\DB::table('cache')->count(), 'the login rate limiter wrote to the database cache table');
    }

    public function test_ads_campaign_expiry_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('10 0 * * *  php artisan ads:expire-campaigns')
            ->expectsOutputToContain('15 3 * * *  php artisan seats:expire')
            ->assertSuccessful();
    }

    public function test_no_proxy_is_trusted_by_default(): void
    {
        $this->assertNull(config('trustedproxy.proxies'));

        $this->get('/login', ['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'])->assertOk();
        $this->assertSame('127.0.0.1', request()->ip());
        $this->assertFalse(request()->isSecure());
    }
}
