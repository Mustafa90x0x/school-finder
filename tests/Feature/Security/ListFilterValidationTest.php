<?php

namespace Tests\Feature\Security;

use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Fee;
use App\Models\Opportunity;
use App\Models\User;
use Tests\Feature\Api\ApiTestCase;

/**
 * S-3 / S-4 (docs/PDF_PAGES_1_26_AUDIT.md §6): مرشح غير صالح في قوائم M02–M05 لا يصير
 * استعلاماً بلا ترشيح. الطلب لا يُرجع بيانات؛ يُعاد توجيهه بلا المفتاح المرفوض ومعه خطأ
 * في حقيبة «filters». والمرشحات الصالحة تبقى كما كانت.
 */
class ListFilterValidationTest extends ApiTestCase
{
    private const FILTERS_BAG = 'filters';

    private function otherBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)
            ->where('id', '!=', $this->branch()->id)->orderBy('id')->firstOrFail();
    }

    /** مستخدم مقصور على الفرع الأول وله شاشات M02–M05 وسجلاتها. */
    private function scopedUser(): User
    {
        return $this->branchScopedUser([$this->branch()->id], [
            'm02.screen', 'm02.record', 'm03.screen', 'm03.record',
            'm04.screen', 'm04.record', 'm04.export', 'm05.screen',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* M02 — /leads                                                        */
    /* ------------------------------------------------------------------ */

    public function test_m02_invalid_branch_and_status_are_rejected_not_ignored(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get('/leads?branch=999999&status=bogus&tab=all')
            ->assertRedirect('/leads?tab=all')
            ->assertSessionHasErrors(['branch', 'status'], null, self::FILTERS_BAG);
    }

    public function test_m02_invalid_source_is_rejected(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get('/leads?source=carrier-pigeon')
            ->assertRedirect('/leads')
            ->assertSessionHasErrors(['source'], null, self::FILTERS_BAG);
    }

    public function test_m02_redirect_keeps_the_valid_filters_and_drops_only_the_rejected_one(): void
    {
        $branch = $this->branch();

        $response = $this->actingAs($this->primaryAdmin())
            ->get('/leads?branch='.$branch->id.'&status=bogus');

        $response->assertRedirect('/leads?branch='.$branch->id)
            ->assertSessionHasErrors(['status'], null, self::FILTERS_BAG)
            ->assertSessionDoesntHaveErrors(['branch'], null, self::FILTERS_BAG);
    }

    public function test_m02_out_of_scope_branch_is_rejected_for_a_branch_scoped_user(): void
    {
        $this->actingAs($this->scopedUser())
            ->get('/leads?branch='.$this->otherBranch()->id)
            ->assertRedirect('/leads')
            ->assertSessionHasErrors(['branch'], null, self::FILTERS_BAG);
    }

    public function test_m02_cross_organization_branch_and_year_are_rejected(): void
    {
        $rival = $this->rivalTenant(['M02']);

        $this->actingAs($this->primaryAdmin())
            ->get('/leads?branch='.$rival['branch']->id.'&year='.$rival['year']->id)
            ->assertSessionHasErrors(['branch', 'year'], null, self::FILTERS_BAG);
    }

    public function test_m02_unknown_assignee_and_campaign_are_rejected(): void
    {
        $rival = $this->rivalTenant(['M02']);

        $this->actingAs($this->primaryAdmin())
            ->get('/leads?assignee='.$rival['user']->id.'&campaign=999999')
            ->assertSessionHasErrors(['assignee', 'campaign'], null, self::FILTERS_BAG);
    }

    public function test_m02_inquiry_tab_validates_status_against_inquiry_statuses(): void
    {
        $admin = $this->primaryAdmin();

        $this->actingAs($admin)->get('/leads?tab=inquiries&status=delivered')->assertOk();
        $this->actingAs($admin)->get('/leads?tab=inquiries&status=new')
            ->assertSessionHasErrors(['status'], null, self::FILTERS_BAG);
        $this->actingAs($admin)->get('/leads?tab=all&status=delivered')
            ->assertSessionHasErrors(['status'], null, self::FILTERS_BAG);
    }

    public function test_m02_valid_filters_behave_as_before(): void
    {
        $admin = $this->primaryAdmin();
        $branch = $this->branch();
        $lead = Opportunity::where('branch_id', $branch->id)->firstOrFail();

        $this->actingAs($admin)
            ->get('/leads?branch='.$branch->id.'&status='.$lead->status.'&source='.$lead->source.'&assignee=none&campaign=none&year='.$lead->academic_year_id.'&due=0')
            ->assertOk()
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/leads')->assertOk();
    }

    public function test_m02_rejected_filter_page_shows_the_error_summary(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->followingRedirects()
            ->get('/leads?status=bogus')
            ->assertOk()
            ->assertSee(__('messages.filters.summary_title'));
    }

    /* ------------------------------------------------------------------ */
    /* M03 — /visits                                                       */
    /* ------------------------------------------------------------------ */

    public function test_m03_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get('/visits?tab=list&branch=999999&status=bogus&type=teleport&coordinator=abc')
            ->assertRedirect('/visits?tab=list')
            ->assertSessionHasErrors(['branch', 'status', 'type', 'coordinator'], null, self::FILTERS_BAG);
    }

    public function test_m03_out_of_scope_branch_is_rejected_on_list_and_export(): void
    {
        $user = $this->scopedUser();
        $other = $this->otherBranch()->id;

        $this->actingAs($user)->get('/visits?branch='.$other)
            ->assertSessionHasErrors(['branch'], null, self::FILTERS_BAG);
        $this->actingAs($user)->get('/visits/export?branch='.$other)
            ->assertRedirect()
            ->assertSessionHasErrors(['branch'], null, self::FILTERS_BAG);
    }

    public function test_m03_valid_filters_behave_as_before(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get('/visits?tab=list&branch='.$this->branch()->id.'&status=booked&type=school_visit&coordinator=none')
            ->assertOk();
    }

    /* ------------------------------------------------------------------ */
    /* M04 — /applications                                                 */
    /* ------------------------------------------------------------------ */

    public function test_m04_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get('/applications?status=bogus&branch=999999&source=x&year=999999')
            ->assertRedirect('/applications')
            ->assertSessionHasErrors(['status', 'branch', 'source', 'year'], null, self::FILTERS_BAG);
    }

    public function test_m04_export_with_invalid_status_does_not_export_everything(): void
    {
        $response = $this->actingAs($this->primaryAdmin())->get('/applications/export?status=bogus');

        $response->assertRedirect()->assertSessionHasErrors(['status'], null, self::FILTERS_BAG);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'applications.exported']);
    }

    public function test_m04_out_of_scope_branch_is_rejected(): void
    {
        $this->actingAs($this->scopedUser())
            ->get('/applications?branch='.$this->otherBranch()->id)
            ->assertSessionHasErrors(['branch'], null, self::FILTERS_BAG);
    }

    public function test_m04_valid_filters_behave_as_before(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get('/applications?status=submitted&branch='.$this->branch()->id.'&source=whatsapp')
            ->assertOk();
    }

    /* ------------------------------------------------------------------ */
    /* M05 — /seats                                                        */
    /* ------------------------------------------------------------------ */

    public function test_m05_invalid_and_cross_organization_filters_are_rejected(): void
    {
        $rival = $this->rivalTenant(['M05']);

        $this->actingAs($this->primaryAdmin())
            ->get('/seats?tab=fees&branch='.$rival['branch']->id.'&year=999999')
            ->assertRedirect('/seats?tab=fees')
            ->assertSessionHasErrors(['branch', 'year'], null, self::FILTERS_BAG);
    }

    public function test_m05_out_of_scope_branch_is_rejected(): void
    {
        $this->actingAs($this->scopedUser())
            ->get('/seats?branch='.$this->otherBranch()->id)
            ->assertSessionHasErrors(['branch'], null, self::FILTERS_BAG);
    }

    public function test_m05_fee_guide_respects_the_users_branch_scope(): void
    {
        $own = $this->branch();
        $other = $this->otherBranch();
        $year = $this->year();

        Fee::create(['organization_id' => $own->organization_id, 'branch_id' => $own->id, 'academic_year_id' => $year->id,
            'name' => 'Own Branch Fee Probe', 'kind' => 'admission', 'amount' => 100, 'active' => true]);
        Fee::create(['organization_id' => $other->organization_id, 'branch_id' => $other->id, 'academic_year_id' => $year->id,
            'name' => 'Other Branch Fee Probe', 'kind' => 'admission', 'amount' => 100, 'active' => true]);

        $this->actingAs($this->scopedUser())
            ->get('/seats?tab=fees')
            ->assertOk()
            ->assertSee('Own Branch Fee Probe')
            ->assertDontSee('Other Branch Fee Probe');

        $this->actingAs($this->primaryAdmin())
            ->get('/seats?tab=fees')
            ->assertSee('Own Branch Fee Probe')
            ->assertSee('Other Branch Fee Probe');
    }

    public function test_m05_valid_filters_behave_as_before(): void
    {
        $capacity = Capacity::firstOrFail();

        $this->actingAs($this->primaryAdmin())
            ->get('/seats?branch='.$capacity->branch_id.'&year='.$capacity->academic_year_id)
            ->assertOk();
    }
}
