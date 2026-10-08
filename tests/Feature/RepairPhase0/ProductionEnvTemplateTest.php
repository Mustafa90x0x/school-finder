<?php

namespace Tests\Feature\RepairPhase0;

use Dotenv\Dotenv;
use Tests\TestCase;

/** Repair Phase 0 — DEP-08 / DEP-13 (config) / DEP-28 / DEP-32: the production template. */
class ProductionEnvTemplateTest extends TestCase
{
    /** @return array<string, string|null> */
    private function template(): array
    {
        return Dotenv::parse((string) file_get_contents(base_path('.env.production.example')));
    }

    public function test_template_targets_the_sub_path_production_host_safely(): void
    {
        $env = $this->template();

        $this->assertSame('production', $env['APP_ENV']);
        $this->assertSame('false', $env['APP_DEBUG']);
        $this->assertSame('https://syntrix-eg.com/schoolfinder', $env['APP_URL']);
        $this->assertSame('/schoolfinder', $env['SESSION_PATH']);
        $this->assertSame('true', $env['SESSION_SECURE_COOKIE']);
        $this->assertSame('true', $env['SF_API_REQUIRE_VERIFIED']);
        $this->assertNotSame('log', $env['MAIL_MAILER'], 'log mailer writes reset links to the log');
        $this->assertNotSame('debug', $env['LOG_LEVEL']);
        $this->assertSame('sync', $env['QUEUE_CONNECTION']);
        $this->assertContains($env['CACHE_STORE'], ['database', 'file']);
        $this->assertNotSame('root', $env['DB_USERNAME']);
    }

    public function test_template_contains_no_secrets_and_no_development_urls(): void
    {
        $env = $this->template();

        foreach (['APP_KEY', 'DB_PASSWORD', 'MAIL_PASSWORD', 'DB_HOST', 'DB_DATABASE', 'DB_USERNAME', 'MAIL_USERNAME'] as $key) {
            $this->assertSame('', (string) $env[$key], "{$key} must be filled on the server, not in the template");
        }
        $this->assertArrayNotHasKey('SF_ADMIN_PASSWORD', $env);

        $raw = (string) file_get_contents(base_path('.env.production.example'));
        foreach (['localhost', 'http://', '127.0.0.1:8000', ':8000'] as $needle) {
            $this->assertStringNotContainsString($needle, $raw);
        }
        // The only loopback address allowed is the local clamd socket.
        $this->assertSame(1, substr_count($raw, '127.0.0.1'));
        $this->assertStringContainsString('SF_CLAMAV_HOST=127.0.0.1:3310', $raw);
    }

    public function test_every_env_variable_read_by_the_app_config_is_documented(): void
    {
        $raw = (string) file_get_contents(base_path('.env.production.example'));
        $used = [];
        foreach (glob(config_path('*.php')) as $file) {
            preg_match_all("/env\\('((?:SF|M06)_[A-Z0-9_]+|SESSION_[A-Z_]+|TRUSTED_PROXIES|LOG_DAILY_DAYS)'/", (string) file_get_contents($file), $m);
            $used = array_merge($used, $m[1]);
        }
        $ignored = ['SESSION_CONNECTION', 'SESSION_STORE', 'SESSION_TABLE', 'SESSION_EXPIRE_ON_CLOSE', 'SESSION_HTTP_ONLY', 'SESSION_PARTITIONED_COOKIE'];

        foreach (array_diff(array_unique($used), $ignored) as $key) {
            $this->assertMatchesRegularExpression('/^(# )?'.$key.'=/m', $raw, "{$key} is used in config/ but not documented");
        }
    }
}
