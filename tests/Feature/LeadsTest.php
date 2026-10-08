<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M02 العملاء المحتملون — القائمة، الملف، الحالة، الاستفسارات. */
class LeadsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    public function test_guests_are_redirected_to_login_on_leads(): void
    {
        $this->get('/leads')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_list_and_profile(): void
    {
        // القائمة مرتبة بآخر نشاط ثم الأحدث، ثماني فرص في الصفحة: أول صف هو أحدث فرصة.
        $lead = Opportunity::orderByDesc('last_activity_at')->orderByDesc('id')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee('M02', false)
            ->assertSee($lead->contact_name);

        $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'overview']))
            ->assertOk()
            ->assertSee($lead->full_name)
            ->assertSee(__('messages.leads.tabs_profile.activity'));
    }

    public function test_store_creates_opportunity_and_audit_log(): void
    {
        $branch = Branch::firstOrFail();
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('leads.store'), [
                'branch_id' => $branch->id,
                'academic_year_id' => $year->id,
                'grade' => 'الأول المتوسط',
                'first_name' => 'خالد',
                'last_name' => 'العمري',
                'phone' => '0500000001',
                'source' => 'whatsapp',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $new = Opportunity::where('phone', '0500000001')->firstOrFail();
        $this->assertSame('new', $new->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'opportunity.created',
            'entity_type' => $new->getMorphClass(),
            'entity_id' => (string) $new->id,
            'module' => 'M02',
        ]);
    }

    public function test_store_requires_required_fields_and_valid_branch(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('leads.store'), [
                'branch_id' => 99999,
                'academic_year_id' => 99999,
                'phone' => '05',
            ])
            ->assertSessionHasErrors(['first_name', 'branch_id', 'source'])
            // C-2 (Phase 2): الصف والعام اختياريان عند إنشاء الفرصة (PDF: «السجل يُسمح بأن يكون ناقصًا»)؛
            // يشترطهما الوسم «جاهز للتقديم» وأول حفظ للطلب — docs/PHASE_2_M02_IMPLEMENTATION.md §2.
            ->assertSessionDoesntHaveErrors(['grade']);
    }

    public function test_status_transition_follows_pipeline(): void
    {
        $lead = Opportunity::where('status', 'new')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->patch(route('leads.status', $lead), ['status' => 'contacted'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('contacted', $lead->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'opportunity.status',
            'entity_type' => $lead->getMorphClass(),
            'entity_id' => (string) $lead->id,
        ]);
    }

    public function test_enrolled_cannot_regress(): void
    {
        $lead = Opportunity::where('status', 'enrolled')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->patch(route('leads.status', $lead), ['status' => 'new'])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertSame('enrolled', $lead->fresh()->status);
    }

    public function test_enrolled_requires_decision_previous_stage(): void
    {
        $lead = Opportunity::where('status', 'new')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->patch(route('leads.status', $lead), ['status' => 'enrolled'])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_profile_is_denied_to_user_of_another_organization(): void
    {
        $otherOrg = Organization::create([
            'name' => 'منظمة أخرى',
            'slug' => 'other-org-'.str()->random(6),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $otherUser = User::factory()->create([
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        $lead = Opportunity::firstOrFail();

        $this->actingAs($otherUser)
            ->get(route('leads.show', $lead))
            ->assertStatus(403);
    }

    public function test_the_denied_page_names_the_branch_scope_not_a_permission(): void
    {
        // الرفض هنا فحص نطاق فرع لا فحص صلاحية: المستخدم يملك
        // m02.screen، لكن نطاقه فرع واحد لا غيره. الصفحة كانت
        // تعرض «مطلوب: m02.record» فيوهمه أن منحه إياه سيفتح
        // السجل — ولن يفتحه ما دام الفرع خارج نطاقه.
        $org = Organization::firstOrFail();

        $allowedBranch = Branch::where('organization_id', $org->id)->orderBy('id')->firstOrFail();
        $otherBranch = Branch::where('organization_id', $org->id)
            ->where('id', '!=', $allowedBranch->id)
            ->orderBy('id')
            ->first();

        if ($otherBranch === null) {
            $otherBranch = Branch::create([
                'organization_id' => $org->id,
                'name' => 'فرع خارج النطاق',
                'code' => 'OUTSIDE',
            ]);
        }

        $lead = Opportunity::where('branch_id', $otherBranch->id)->first()
            ?? tap(Opportunity::firstOrFail())->update(['branch_id' => $otherBranch->id]);

        $user = User::factory()->create([
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        RoleUser::create([
            'user_id' => $user->id,
            'organization_id' => $org->id,
            'role_id' => Role::where('key', 'admissions-manager')->value('id'),
            'branch_scope' => [(string) $allowedBranch->id],
        ]);

        $response = $this->actingAs($user)
            ->get(route('leads.show', $lead))
            ->assertStatus(403);

        $response->assertSee(__('messages.state.scope_title'), false);
        $response->assertDontSee('m02.record', false);
    }

    public function test_store_inquiry_records_thread_and_activity(): void
    {
        $lead = Opportunity::where('status', 'new')->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('leads.inquiries.store', $lead), [
                'channel' => 'whatsapp',
                'direction' => 'out',
                'content' => 'رد على الاستفسار وتأكيد موعد الزيارة.',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseHas('inquiries', [
            'opportunity_id' => $lead->id,
            'direction' => 'out',
            'content' => 'رد على الاستفسار وتأكيد موعد الزيارة.',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'inquiry.created',
            'module' => 'M02',
        ]);

        $this->assertNotNull($lead->fresh()->last_activity_at);
    }

    public function test_store_inquiry_requires_valid_channel(): void
    {
        $lead = Opportunity::firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('leads.inquiries.store', $lead), [
                'channel' => 'telegram',
                'direction' => 'in',
                'content' => '',
            ])
            ->assertSessionHasErrors(['channel', 'content']);
    }

    public function test_update_keeps_lead_data_and_logs(): void
    {
        $lead = Opportunity::firstOrFail();
        $oldPhone = $lead->phone;

        $this->actingAs($this->superAdmin())
            ->patch(route('leads.update', $lead), [
                'first_name' => $lead->first_name,
                'phone' => '0500000999',
            ])
            ->assertRedirect();

        $this->assertSame('0500000999', $lead->fresh()->phone);
        $this->assertNotSame($oldPhone, $lead->fresh()->phone);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'opportunity.updated',
            'entity_type' => $lead->getMorphClass(),
            'entity_id' => (string) $lead->id,
        ]);
    }
}
