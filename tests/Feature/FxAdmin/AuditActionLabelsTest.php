<?php

namespace Tests\Feature\FxAdmin;

use App\Models\AuditLog;
use App\Models\DiscountEntitlement;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use App\Services\Team\AuditTrailService;
use Tests\Feature\FxAdmin\Support\AuditActionScanner;
use Tests\Feature\m09m10\M09M10TestCase;

/** سجل التدقيق بالعربية (ص 56): لا مفتاح إجراء خام ولا اسم نموذج إنجليزي. */
class AuditActionLabelsTest extends M09M10TestCase
{
    public function test_every_action_key_emitted_in_code_has_an_arabic_label(): void
    {
        $scan = (new AuditActionScanner)->scan([base_path('app'), base_path('database/seeders')]);

        $this->assertSame([], $scan->unresolved, 'نداء تدقيق بمفتاح لا يمكن تتبّعه: '.implode(', ', $scan->unresolved));
        $this->assertGreaterThan(150, count($scan->keys), 'الماسح لم يجد نداءات التدقيق المتوقعة');
        $this->assertArrayHasKey('campaign.duplicated', $scan->keys);
        $this->assertArrayHasKey('visits.availability.day_closed', $scan->keys, 'المفاتيح عبر دوال مساعدة تُتبَّع');
        $this->assertArrayHasKey('team.member_revoked', $scan->keys, 'المفاتيح داخل تعبير ثلاثي تُجمع');

        app()->setLocale('ar');
        $map = __('fx-admin.audit_actions');
        $missing = array_values(array_filter(array_keys($scan->keys), fn ($k) => ! is_string($map[$k] ?? null)));
        $this->assertSame([], $missing, 'مفاتيح بلا تسمية عربية في lang/ar/fx-admin.php: '.implode(', ', $missing));

        foreach (array_keys($scan->keys) as $key) {
            $label = AuditTrailService::actionLabel($key);
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', $label, "تسمية {$key} تحوي حروفًا لاتينية");
        }
    }

    public function test_unknown_keys_fall_back_to_arabic_never_the_raw_key(): void
    {
        app()->setLocale('ar');

        $this->assertSame('تصدير · حملة', AuditTrailService::actionLabel('campaign.brand_new_exported'));
        $this->assertSame('إجراء على الفوترة', AuditTrailService::actionLabel('billing.something_odd'));
        $this->assertSame('إجراء مسجَّل', AuditTrailService::actionLabel('zzz.qqq'));
        $this->assertSame('استحقاق خصم رقم 7', AuditTrailService::entityFallback('App\\Models\\DiscountEntitlement', '7'));
        $this->assertSame('سجل رقم 3', AuditTrailService::entityFallback('App\\Models\\Nope', '3'));
    }

    public function test_audit_tab_shows_arabic_actions_and_record_names(): void
    {
        $admin = $this->superAdmin();
        $orgId = $admin->organization_id;
        $method = PaymentMethod::create(['organization_id' => $orgId, 'provider' => 'manual', 'currency' => 'EGP', 'label' => 'البنك الأهلي', 'masked' => '•••• 9876']);
        $sub = Subscription::where('organization_id', $orgId)->with('plan')->first();

        $rows = [
            ['campaign.duplicated', 'M07', null, null],
            ['billing.method_added', 'M10', $method->getMorphClass(), $method->id],
            ['discount.linked', 'M05', (new DiscountEntitlement)->getMorphClass(), 999999],
        ];
        if ($sub) {
            $rows[] = ['billing.subscribed', 'M10', $sub->getMorphClass(), $sub->id];
        }
        foreach ($rows as [$action, $module, $type, $id]) {
            AuditLog::create(['organization_id' => $orgId, 'user_id' => $admin->id, 'action' => $action, 'module' => $module,
                'entity_type' => $type, 'entity_id' => $id === null ? null : (string) $id, 'new_values' => ['x' => 1], 'created_at' => now()]);
        }

        $res = $this->actingAs($admin)->get(route('team.index', ['tab' => 'audit']))->assertOk();
        $html = $res->getContent();
        $body = substr($html, strpos($html, '<tbody>'));
        $body = substr($body, 0, strpos($body, '</tbody>'));

        $this->assertStringContainsString('نسخ حملة', $body);
        $this->assertStringContainsString('ربط خصم بطلب', $body);
        $this->assertStringContainsString('البنك الأهلي •••• 9876', $body);
        $this->assertStringContainsString('استحقاق خصم رقم 999999', $body);
        if ($sub) {
            $this->assertStringContainsString('اشتراك · '.e($sub->plan->display_name), $body);
        }
        foreach (['campaign.duplicated', 'discount.linked', 'DiscountEntitlement', 'PaymentMethod', 'Subscription #'] as $raw) {
            $this->assertStringNotContainsString($raw, $body, "ظهر «{$raw}» خامًا في جدول السجل");
        }

        // المرشّحات حبّات بسهم (لا قوائم select أصلية)، والموديول باسمه لا برمزه.
        $res->assertDontSee('<select id="a-action"', false)
            ->assertSee('sf-filter-pill', false)
            ->assertDontSee('M01 · ');
    }

    public function test_audit_export_uses_arabic_labels(): void
    {
        $admin = $this->superAdmin();
        AuditLog::create(['organization_id' => $admin->organization_id, 'user_id' => $admin->id, 'action' => 'discount.linked', 'module' => 'M05',
            'entity_type' => (new DiscountEntitlement)->getMorphClass(), 'entity_id' => '424242', 'created_at' => now()]);

        $csv = $this->actingAs($admin)->get(route('team.audit.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString('ربط خصم بطلب', $csv);
        $this->assertStringContainsString('استحقاق خصم رقم 424242', $csv);
        $this->assertStringNotContainsString('DiscountEntitlement', $csv);
    }
}
