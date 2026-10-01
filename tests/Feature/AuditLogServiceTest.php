<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogServiceTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    public function test_log_creates_entry_with_actor(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user);

        $entry = app(AuditLogService::class)->log(
            action: 'settings.updated',
            module: 'M11',
            entityType: 'setting',
            entityId: 5,
            oldValues: ['key' => 'a'],
            newValues: ['key' => 'b'],
            organizationId: $user->organization_id,
        );

        $this->assertInstanceOf(AuditLog::class, $entry);
        $this->assertSame($user->id, $entry->user_id);
        $this->assertSame('M11', $entry->module);
        $this->assertSame('5', $entry->entity_id);
        $this->assertSame('a', $entry->old_values['key']);
        $this->assertSame('b', $entry->new_values['key']);
    }

    public function test_log_model_change_strips_ignored_fields(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user);

        $branch = Branch::firstOrFail();

        app(AuditLogService::class)->logModelChange(
            $branch,
            action: 'branch.updated',
            old: ['name' => 'old', 'updated_at' => 'x'],
            new: ['name' => 'new', 'updated_at' => 'y'],
        );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'branch.updated',
            'user_id' => $user->id,
        ]);

        $entry = AuditLog::where('action', 'branch.updated')->first();
        $this->assertSame('old', $entry->old_values['name']);
        $this->assertSame('new', $entry->new_values['name']);
        $this->assertArrayNotHasKey('updated_at', $entry->old_values);
    }
}