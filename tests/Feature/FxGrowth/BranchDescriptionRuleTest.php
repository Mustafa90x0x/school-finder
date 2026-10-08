<?php

namespace Tests\Feature\FxGrowth;

use App\Models\Branch;
use App\Models\BranchPublicProfile;
use App\Services\OrgInsightService;
use Tests\Feature\Api\ApiTestCase;

/**
 * ص 28/30: قاعدة واحدة لوصف الفرع العام في كل الأسطح (m06.completeness.branch_description).
 * اختياري (الافتراضي، قرار معلق) → النظرة العامة «اختياري» والفروع لا تعرضه عيبًا مانعًا.
 * إلزامي → النظرة العامة «إلزامي» والفروع «مسودة — الوصف ناقص».
 */
class BranchDescriptionRuleTest extends ApiTestCase
{
    private function branchWithoutDescription(): Branch
    {
        $branch = Branch::where('organization_id', $this->primaryOrg()->id)->where('is_active', true)->orderBy('id')->firstOrFail();
        BranchPublicProfile::updateOrCreate(['branch_id' => $branch->id], ['public_description' => null]);

        return $branch;
    }

    private function surfaces(Branch $branch): array
    {
        $svc = app(OrgInsightService::class);
        $item = $svc->completenessItems($this->primaryOrg())->firstWhere('key', 'branch_description.'.$branch->id);
        $card = $svc->branchCards($this->primaryOrg(), $this->primaryAdmin())->first(fn ($c) => $c['branch']->id === $branch->id);

        return [$item, $card];
    }

    public function test_optional_rule_branches_tab_shows_neutral_hint_not_draft_defect(): void
    {
        config(['m06.completeness.branch_description' => 'optional']);
        $branch = $this->branchWithoutDescription();
        [$item, $card] = $this->surfaces($branch);

        $this->assertFalse($item['required']);
        $this->assertNotSame('missing_description', $card['state']);
        $this->assertTrue($card['description_missing']);

        $this->actingAs($this->primaryAdmin())->get(route('organization.index', ['tab' => 'branches']))->assertOk()
            ->assertDontSee(__('m06.branches.states.missing_description'))
            ->assertSee(__('m06.branches.no_description'));
    }

    public function test_required_rule_both_surfaces_mark_description_required(): void
    {
        config(['m06.completeness.branch_description' => 'required']);
        $branch = $this->branchWithoutDescription();
        [$item, $card] = $this->surfaces($branch);

        $this->assertTrue($item['required']);
        $this->assertSame('missing_description', $card['state']);

        $this->actingAs($this->primaryAdmin())->get(route('organization.index', ['tab' => 'branches']))->assertOk()
            ->assertSee(__('m06.branches.states.missing_description'))
            ->assertDontSee(__('m06.branches.no_description'));
    }
}
