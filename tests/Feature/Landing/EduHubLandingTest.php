<?php

namespace Tests\Feature\Landing;

use App\Models\Branch;
use App\Models\Opportunity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** موقع EduHub العام: الصفحات العامة ونموذج العرض التوضيحي ← فرصة M02. */
class EduHubLandingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_home_and_questions_render_for_guests(): void
    {
        $this->get('/')->assertOk()->assertSee('EduHub');

        $this->get(route('eduhub.questions'))->assertOk();
    }

    public function test_demo_request_json_creates_unassigned_opportunity_in_public_target(): void
    {
        $branch = Branch::orderBy('id')->firstOrFail();
        $before = Opportunity::count();

        $this->postJson(route('demo-requests.store'), [
            'name' => 'أحمد محمد',
            'phone' => '+20 100 000 0001',
            'institution' => 'مدرسة النيل',
            'email' => 'head@nile.test',
            'notes' => 'نريد إدارة القبول',
            'source_feature' => 'admissions',
            'source_cta' => 'drawer_request_demo',
        ])->assertCreated()->assertJsonPath('ok', true);

        $this->assertSame($before + 1, Opportunity::count());

        $opportunity = Opportunity::where('phone', '+20 100 000 0001')->firstOrFail();
        $this->assertSame('new', $opportunity->status);
        $this->assertSame('new', $opportunity->crm_stage);
        $this->assertSame('open', $opportunity->outcome);
        $this->assertSame('form', $opportunity->source);
        $this->assertSame($branch->organization_id, $opportunity->organization_id);
        $this->assertSame($branch->id, $opportunity->branch_id);
        $this->assertNull($opportunity->created_by);
        $this->assertStringContainsString('أحمد محمد', $opportunity->first_name);
        $this->assertStringContainsString('مدرسة النيل', (string) $opportunity->notes);
        $this->assertStringContainsString('admissions', (string) $opportunity->notes);
        $this->assertStringContainsString('نريد إدارة القبول', (string) $opportunity->notes);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'opportunity.created',
            'module' => 'M02',
            'entity_type' => $opportunity->getMorphClass(),
            'entity_id' => (string) $opportunity->id,
            'organization_id' => $opportunity->organization_id,
        ]);
    }

    public function test_demo_request_requires_name_and_valid_phone(): void
    {
        $before = Opportunity::count();

        $this->postJson(route('demo-requests.store'), ['name' => '', 'phone' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone']);

        $this->assertSame($before, Opportunity::count());
    }

    public function test_demo_request_without_js_redirects_back_with_flash(): void
    {
        $this->from(route('eduhub.index'))
            ->post(route('demo-requests.store'), [
                'name' => 'سارة',
                'phone' => '01000000002',
            ])
            ->assertRedirect(route('eduhub.index'))
            ->assertSessionHas('eduhub_flash');

        $this->assertDatabaseHas('opportunities', ['phone' => '01000000002', 'status' => 'new']);
    }
}
