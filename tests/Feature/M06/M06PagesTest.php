<?php

namespace Tests\Feature\M06;

use App\Models\OrganizationCredential;
use App\Models\OrganizationPublishLog;
use App\Models\User;
use Tests\Feature\Api\ApiTestCase;

/** M06 (لوحة التصميم ص 28–37) — الشاشات العشر: المحتوى من البيانات، الحالات الفارغة، العرض فقط، القرارات المعلقة. */
class M06PagesTest extends ApiTestCase
{
    private function tab(string $tab, ?User $user = null, array $q = [])
    {
        return $this->actingAs($user ?? $this->primaryAdmin())->get(route('organization.index', ['tab' => $tab] + $q))->assertOk();
    }

    public function test_overview_shows_weighted_completeness_unpublished_changes_and_side_cards(): void
    {
        OrganizationCredential::create(['organization_id' => $this->primaryOrg()->id, 'title' => 'ترخيص قريب الانتهاء', 'expires_at' => now()->addDays(5)]);

        $this->tab('overview')
            ->assertSee(__('m06.overview.completeness'))
            ->assertSee(__('m06.overview.completeness_hint'))
            ->assertSee(__('m06.overview.unpublished'))
            ->assertSee(__('m06.overview.pub_status'))
            ->assertSee(__('m06.overview.publish_owner_value'))  // NEEDS_DECISION
            ->assertSee('ترخيص قريب الانتهاء')
            ->assertSee(__('m06.overview.other_modules'))
            ->assertSee(__('m06.overview.virtual_tour_sub'))
            ->assertSee('role="progressbar"', false);
    }

    public function test_each_tab_renders_its_design_sections(): void
    {
        $this->tab('basic')->assertSee(__('m06.basics.notice'))->assertSee(__('m06.fields.legal_name'))
            ->assertSee(__('m06.basics.short_hint'))->assertSee(__('m06.basics.logo_title'))->assertSee(__('m06.basics.address_title'))
            ->assertSee(__('m06.not_connected_maps'));
        $this->tab('branches')->assertSee(__('m06.branches.notice'))->assertSee(__('m06.branches.edit_public'))
            ->assertSee(__('m06.branches.no_description'))->assertSee(__('m06.branches.readonly_title'));
        $this->tab('programs')->assertSee(__('m06.programs.col_curriculum'))->assertSee(__('m06.programs.statuses.future'))
            ->assertSee(__('m06.programs.policy_title'))->assertSee(__('m06.programs.stats_open'));
        $this->tab('facilities')->assertSee(__('m06.services.col_branches'))->assertSee(__('m06.services.transport_lines_value'))
            ->assertSee(__('m06.services.tour_title'));
        $this->tab('media')->assertSee(__('m06.media.upload'))->assertSee(__('m06.media.choose_cover'))
            ->assertSee(__('m06.media.size_images_value'));
        $this->tab('publish')->assertSee(__('messages.org.ui.preview_card'))->assertSee(__('m06.pub_states.published'));
        $this->tab('reviews')->assertSee(__('m06.reviews.notice'))->assertSee(__('m06.reviews.summary_title'))
            ->assertSee(__('m06.reviews.flag'))->assertDontSee(__('messages.org.review_new'));
        $this->tab('followers')->assertSee(__('m06.followers.notice'))->assertSee(__('m06.followers.interest_title'))
            ->assertSee(__('m06.followers.audience_value'))->assertDontSee('follower1@example.test');
        $this->tab('publishlog')->assertSee(__('m06.versions.current_draft'))->assertSee(__('m06.versions.version', ['rev' => 1]))
            ->assertSee(__('m06.versions.restore'));
    }

    public function test_review_filters_narrow_the_list(): void
    {
        $this->tab('reviews', null, ['show' => 'unanswered'])->assertSee('aria-pressed="true"', false);
        $this->tab('reviews', null, ['rating' => 1])->assertSee(__('m06.reviews.filtered_empty'));
    }

    public function test_read_only_user_sees_disabled_actions_with_reason(): void
    {
        $viewer = $this->userWithPermissions([['module' => 'M06', 'key' => 'm06.screen']], $this->primaryOrg());

        $this->tab('basic', $viewer)->assertSee(__('m06.states.read_only'))->assertSee('<fieldset disabled', false);
        $this->tab('programs', $viewer)->assertSee('title="'.e(__('m06.no_write')).'"', false);
        $this->tab('reviews', $viewer)->assertSee('title="'.e(__('m06.no_export')).'"', false);
    }

    public function test_empty_states_for_a_new_organization(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M06', 'key' => 'm06.screen'], ['module' => 'M06', 'key' => 'm06.record'],
        ]);

        $this->tab('overview', $user)->assertSee(__('m06.states.empty_profile_title'));
        $this->tab('branches', $user)->assertSee(__('m06.branches.empty_title'));
        $this->tab('programs', $user)->assertSee(__('m06.programs.empty_title'));
        $this->tab('facilities', $user)->assertSee(__('m06.services.empty_title'));
        $this->tab('media', $user)->assertSee(__('m06.media.empty_title'));
        $this->tab('reviews', $user)->assertSee(__('m06.reviews.empty_title'));
        $this->tab('followers', $user)->assertSee(__('m06.followers.empty_title'));
        $this->tab('publishlog', $user)->assertSee(__('m06.versions.empty_title'));
        $this->tab('publish', $user)->assertSee(__('m06.pub_states.draft'));
    }

    public function test_versions_without_snapshot_disable_preview_and_restore(): void
    {
        OrganizationPublishLog::where('organization_id', $this->primaryOrg()->id)->update(['snapshot' => null]);

        $this->tab('publishlog')->assertSee('title="'.e(__('m06.versions.no_snapshot')).'"', false);
    }
}
