<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M06 ملف المؤسسة — البيانات الأساسية، الفروع، البرامج، المرافق، الوسائط، النشر، المراجعات، المتابعون، سجل النشر، النطاق. */
class OrgM06Test extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function makeProgram(string $stage = 'initial', bool $active = true): OrganizationProgram
    {
        return OrganizationProgram::create([
            'organization_id' => $this->superAdmin()->organization_id,
            'name' => 'برنامج اختبار',
            'stage' => $stage,
            'description' => 'برنامج تجريبي',
            'is_active' => $active,
            'sort' => 0,
        ]);
    }

    public function test_guests_are_redirected_to_login_on_organization(): void
    {
        $this->get('/organization')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_organization_index_with_all_tabs(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('organization.index'))
            ->assertOk()
            ->assertSee('M06', false)
            ->assertSee(__('messages.org.tabs.overview'))
            ->assertSee(__('messages.org.tabs.basic'))
            ->assertSee(__('messages.org.tabs.branches'))
            ->assertSee(__('messages.org.tabs.programs'))
            ->assertSee(__('messages.org.tabs.facilities'))
            ->assertSee(__('messages.org.tabs.media'))
            ->assertSee(__('messages.org.tabs.publish'))
            ->assertSee(__('messages.org.tabs.reviews'))
            ->assertSee(__('messages.org.tabs.followers'))
            ->assertSee(__('messages.org.tabs.publishlog'))
            ->assertSee(__('messages.org.published_badge'));
    }

    public function test_unknown_tab_falls_back_to_overview(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('organization.index', ['tab' => 'unknown']))
            ->assertOk()
            ->assertSee(__('messages.org.overview_title'));
    }

    public function test_reviews_tab_can_be_filtered_by_status(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('organization.index', ['tab' => 'reviews', 'status' => 'pending']))
            ->assertOk()
            ->assertSee(__('messages.org.review_statuses.pending.label'));
    }

    public function test_profile_can_be_updated_with_audit(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('organization.profile.update'), [
                'name' => 'SF الأكاديمية الحديثة',
                'tagline' => 'تعليم يبني المستقبل',
                'license_no' => 'SF-9999',
                'founded_year' => 2015,
                'accreditation' => 'اعتماد اختبار',
                'address' => 'الرياض — حي الملقا',
                'website' => 'https://academy.example',
                'phone' => '+966 11 555 9999',
                'email' => 'contact@academy.example',
                'about' => 'نبذة محدثة بعد التعديل.',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $org = Organization::findOrFail($user->organization_id);
        $this->assertSame('SF الأكاديمية الحديثة', $org->name);
        $this->assertSame('academy.example', parse_url($org->website, PHP_URL_HOST));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.profile_updated',
            'module' => 'M06',
        ]);
    }

    public function test_profile_update_requires_name(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('organization.profile.update'), ['name' => '', 'email' => 'not-an-email'])
            ->assertRedirect()
            ->assertSessionHasErrors('profile_form');
    }

    public function test_branch_can_be_created_and_audited(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('organization.branches.store'), [
                'name' => 'فرع الياسمين',
                'code' => 'YS',
                'phone' => '+966 55 000 1111',
                'address' => 'الرياض — الياسمين',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $branch = Branch::where('code', 'YS')->firstOrFail();
        $this->assertSame('فرع الياسمين', $branch->name);
        $this->assertTrue($branch->is_active);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.branch_created',
            'module' => 'M06',
        ]);
    }

    public function test_branch_requires_valid_code(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('organization.branches.store'), ['name' => 'فرع', 'code' => 'رمز غير صالح!'])
            ->assertRedirect()
            ->assertSessionHasErrors('branch_form');
    }

    public function test_branch_can_be_toggled_with_audit(): void
    {
        $branch = Branch::firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('organization.branches.toggle', $branch))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertFalse($branch->fresh()->is_active);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.branch_toggled',
            'module' => 'M06',
        ]);
    }

    public function test_program_can_be_created_and_audited(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('organization.programs.store'), [
                'name' => 'التمهيدي — برنامج تجريبي',
                'stage' => 'initial',
                'description' => 'برنامج اختبار المرحلة الابتدائية.',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $program = OrganizationProgram::where('name', 'التمهيدي — برنامج تجريبي')->firstOrFail();
        $this->assertSame('initial', $program->stage);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.program_created',
            'module' => 'M06',
        ]);
    }

    public function test_program_rejects_unknown_stage(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('organization.programs.store'), ['name' => 'برنامج', 'stage' => 'university'])
            ->assertRedirect()
            ->assertSessionHasErrors('program_form');
    }

    public function test_facility_can_be_created_and_toggled_with_audit(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('organization.facilities.store'), [
                'name' => 'معمل العلوم',
                'type' => 'lab',
                'capacity' => 24,
                'status' => 'active',
                'notes' => 'تجهيزات حديثة.',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $facility = OrganizationFacility::where('name', 'معمل العلوم')->firstOrFail();
        $this->assertSame('lab', $facility->type);
        $this->assertSame('active', $facility->status);

        $this->actingAs($user)
            ->post(route('organization.facilities.toggle', $facility))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('maintenance', $facility->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.facility_created',
            'module' => 'M06',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.facility_toggled',
            'module' => 'M06',
        ]);
    }

    public function test_media_featured_flag_is_unique(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('organization.media.store'), ['title' => 'الأول', 'type' => 'photo', 'url' => 'https://x.example/first.jpg', 'is_featured' => 1])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->actingAs($user)
            ->post(route('organization.media.store'), ['title' => 'الثاني', 'type' => 'photo', 'url' => 'https://x.example/second.jpg', 'is_featured' => 1])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $media = OrganizationMedia::where('organization_id', $user->organization_id)->where('is_featured', true)->get();
        $this->assertCount(1, $media);
        $this->assertSame('الثاني', $media->first()->title);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.media_created',
            'module' => 'M06',
        ]);
    }

    public function test_media_can_be_removed_with_audit(): void
    {
        $user = $this->superAdmin();
        $media = OrganizationMedia::where('organization_id', $user->organization_id)->firstOrFail();

        $this->actingAs($user)
            ->delete(route('organization.media.destroy', $media))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseMissing('organization_media', ['id' => $media->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.media_removed',
            'module' => 'M06',
        ]);
    }

    public function test_review_can_be_created_and_moderated_with_audit(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('organization.reviews.store'), [
                'reviewer_name' => 'مختبر التقييم',
                'rating' => 4,
                'comment' => 'رأي تجريبي.',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $review = OrganizationReview::where('reviewer_name', 'مختبر التقييم')->firstOrFail();
        $this->assertSame('pending', $review->status);

        $this->actingAs($user)
            ->patch(route('organization.reviews.status', $review), ['status' => 'approved'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $fresh = $review->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertSame($user->id, $fresh->reviewed_by);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.review_created',
            'module' => 'M06',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.review_status',
            'module' => 'M06',
        ]);
    }

    public function test_review_rejects_invalid_rating(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('organization.reviews.store'), [
                'reviewer_name' => 'مقيّم',
                'rating' => 6,
                'comment' => 'خارج النطاق.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('review_form');
    }

    public function test_follower_can_be_added_and_removed_with_audit(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('organization.followers.store'), [
                'name' => 'متابع تجريبي',
                'contact' => 'follower@example.test',
                'source' => 'social',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $follower = OrganizationFollower::where('name', 'متابع تجريبي')->firstOrFail();
        $this->assertSame('social', $follower->source);

        $this->actingAs($user)
            ->delete(route('organization.followers.destroy', $follower))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertDatabaseMissing('organization_followers', ['id' => $follower->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.follower_created',
            'module' => 'M06',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.follower_removed',
            'module' => 'M06',
        ]);
    }

    public function test_publish_is_blocked_while_data_is_incomplete(): void
    {
        $user = $this->superAdmin();
        $org = Organization::findOrFail($user->organization_id);

        $this->actingAs($user)->post(route('organization.unpublish'));

        $org->update(['website' => null, 'phone' => null, 'email' => null]);

        $this->actingAs($user)
            ->post(route('organization.publish'), ['note' => 'نسخة ناقصة'])
            ->assertRedirect()
            ->assertSessionHasErrors('publish_form');

        $this->assertFalse($org->fresh()->is_published);
        $this->assertDatabaseMissing('organization_publish_logs', ['note' => 'نسخة ناقصة']);
    }

    public function test_publish_records_revision_log_and_audit(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('organization.publish'), ['note' => 'منقحة للعرض العام'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $org = Organization::findOrFail($user->organization_id);
        $this->assertTrue($org->is_published);
        $this->assertSame(2, $org->published_rev);

        $this->assertDatabaseHas('organization_publish_logs', [
            'organization_id' => $org->id,
            'action' => 'published',
            'rev' => 2,
            'note' => 'منقحة للعرض العام',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.published',
            'module' => 'M06',
        ]);
    }

    public function test_unpublish_records_log_and_audit(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->post(route('organization.unpublish'), ['note' => 'إيقاف مؤقت'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $org = Organization::findOrFail($user->organization_id);
        $this->assertFalse($org->is_published);

        $this->assertDatabaseHas('organization_publish_logs', [
            'organization_id' => $org->id,
            'action' => 'unpublished',
            'note' => 'إيقاف مؤقت',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.unpublished',
            'module' => 'M06',
        ]);
    }

    public function test_record_actions_denied_to_user_of_another_organization(): void
    {
        $otherOrg = Organization::create([
            'name' => 'مؤسسة أخرى',
            'slug' => 'other-org-' . str()->random(6),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $otherUser = User::factory()->create([
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        RoleUser::create([
            'user_id' => $otherUser->id,
            'organization_id' => $otherOrg->id,
            'role_id' => Role::where('key', 'super-admin')->value('id'),
            'branch_scope' => null,
        ]);

        $branch = Branch::firstOrFail();
        $program = OrganizationProgram::firstOrFail();
        $facility = OrganizationFacility::firstOrFail();
        $media = OrganizationMedia::firstOrFail();
        $review = OrganizationReview::firstOrFail();
        $follower = OrganizationFollower::firstOrFail();

        $this->actingAs($otherUser)
            ->post(route('organization.branches.toggle', $branch))
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post(route('organization.programs.toggle', $program))
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post(route('organization.facilities.toggle', $facility))
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->delete(route('organization.media.destroy', $media))
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->patch(route('organization.reviews.status', $review), ['status' => 'approved'])
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->delete(route('organization.followers.destroy', $follower))
            ->assertStatus(403);
    }
}