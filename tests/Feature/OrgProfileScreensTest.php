<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M06 — مراجعة «ملف المؤسسة» بلغة المرجع: شريط حالة النشر، الجاهزية بروابط، معاينة الصفحة العامة،
 * نشر نسخة جديدة وهي منشورة، وتعديلات لم تُنشر، وتقييم النجوم الصحيح.
 */
class OrgProfileScreensTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function org(): Organization
    {
        return Organization::findOrFail($this->admin()->organization_id);
    }

    public function test_header_has_status_pill_and_tabs_without_counts(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('organization.index'))
            ->assertOk()
            ->assertDontSee(__('messages.org.kpi_rating_hint'))
            ->assertSee(__('messages.org.tabs.facilities'))
            ->getContent();

        $this->assertStringNotContainsString('sf-tab-count', $html);
        $this->assertTrue(collect(__('messages.org.ui.status_pill'))->contains(fn ($label) => str_contains($html, $label)));
    }

    public function test_draft_review_and_publish_flow(): void
    {
        $this->actingAs($this->admin());
        $org = $this->org();
        if (! $org->is_published) {
            $this->post(route('organization.publish'))->assertSessionHasNoErrors();
        }

        $this->post(route('organization.profile.update'), [
            'name' => $org->name, 'description' => 'وصف جديد', 'phone' => $org->phone, 'email' => $org->email,
            'address' => $org->address, 'website' => $org->website, 'tagline' => $org->tagline,
            'about' => $org->about, 'license_no' => $org->license_no, 'founded_year' => $org->founded_year, 'accreditation' => $org->accreditation,
        ])->assertSessionHasNoErrors();

        // لوحة التصميم (ص 34): مسودة مكتملة الإلزاميات = «جاهزة للمراجعة»، والتسمية «الوصف المختصر».
        $this->get(route('organization.index', ['tab' => 'publish']))
            ->assertSee(__('m06.pub_states.ready'))
            ->assertSee(__('messages.org.ui.changes_title'))
            ->assertSee(__('m06.fields.description'))
            ->assertSee(__('messages.org.ui.badge_unpublished'))
            ->assertSee(__('m06.publish.ready_line'))
            ->assertSee(__('messages.org.ui.submit_review'));

        $this->post(route('organization.draft'))->assertSessionHas('sf_toast');
        $this->assertDatabaseHas('audit_logs', ['action' => 'org.draft_saved']);

        $this->post(route('organization.submit-review'), ['note' => 'تحديث الوصف'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->org()->review_requested_at);
        $this->assertDatabaseHas('organization_publish_logs', ['action' => 'submitted']);

        $this->get(route('organization.index', ['tab' => 'publish']))
            ->assertSee(__('messages.org.ui.status_pill.review'))
            ->assertSee(__('messages.org.ui.approve_publish'));

        $rev = $this->org()->published_rev;
        $this->post(route('organization.publish'))->assertSessionHasNoErrors();
        $this->assertSame($rev + 1, $this->org()->published_rev);
        $this->assertNull($this->org()->review_requested_at);

        $this->get(route('organization.index', ['tab' => 'publish']))
            ->assertSee(__('m06.pub_states.published'))
            ->assertSee(__('m06.publish.versions'))
            ->assertSee(__('messages.org.ui.no_changes'));

        // لا شيء يُرسل للمراجعة بلا تغييرات.
        $this->post(route('organization.submit-review'))->assertSessionHasErrors('publish');
    }

    public function test_preview_filters_language_branch_and_owner_module_chips(): void
    {
        $org = $this->org();
        $branch = \App\Models\Branch::where('organization_id', $org->id)->where('is_active', true)->orderByDesc('id')->firstOrFail();

        $this->actingAs($this->admin())
            ->get(route('organization.index', ['tab' => 'publish', 'branch' => $branch->id]))
            ->assertOk()
            ->assertSee(__('messages.org.ui.preview_card'))
            ->assertSee(__('messages.org.ui.cover'))
            ->assertSee(__('messages.org.ui.cta_apply'))
            ->assertSee(__('messages.org.ui.cta_inquiry'))
            ->assertSee(__('messages.org.ui.impact_title'))
            ->assertSee(__('messages.org.ui.impact_note'))
            ->assertSee($org->name)
            ->assertSee(__('messages.org.ui.f_branch').':', false)
            ->assertSee($branch->name);

        $this->get(route('organization.index', ['tab' => 'publish', 'lang' => 'en']))
            ->assertSee(__('messages.org.ui.cta_apply', [], 'en'))
            ->assertSee('dir="ltr"', false);
    }

    public function test_reviews_show_the_actual_rating_and_named_actions(): void
    {
        OrganizationReview::create([
            'organization_id' => $this->admin()->organization_id,
            'reviewer_name' => 'تقييم نجمتين', 'rating' => 2, 'comment' => 'متوسط', 'status' => 'pending',
        ]);

        $this->actingAs($this->admin())
            ->get(route('organization.index', ['tab' => 'reviews']))
            ->assertSee(__('messages.org.ui.stars', ['rating' => 2]))
            ->assertSee('★★<span', false)
            // لوحة التصميم (ص 35): لا اعتماد/إخفاء من المؤسسة؛ الإجراء المسمى هو الرد العام.
            ->assertSee(__('m06.reviews.reply').': ', false);
    }

    public function test_missing_requirement_blocks_review_and_links_to_its_tab(): void
    {
        $this->org()->update(['website' => null, 'is_published' => false]);

        $this->actingAs($this->admin())
            ->get(route('organization.index', ['tab' => 'publish']))
            ->assertSee(__('messages.org.ui.missing_title'))
            ->assertSee(__('messages.org.field_website'))
            ->assertSee(__('messages.org.ui.required_badge'))
            ->assertSee(__('messages.org.ui.footer_missing_1'))
            ->assertSee(__('messages.org.ui.fix_missing'))
            ->assertSee(route('organization.index', ['tab' => 'basic']), false);

        $this->post(route('organization.submit-review'))->assertSessionHasErrors('publish');
        $this->assertNull($this->org()->review_requested_at);
    }
}
