<?php

namespace Tests\Feature;

use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\User;
use App\Services\CampaignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M07 — التنقل بين خطوات معالج إنشاء الحملة الأربع. */
class CampaignWizardNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function draftWithBasics(): AdsCampaign
    {
        $this->actingAs($this->admin())
            ->post(route('campaigns.step.store', ['step' => 1]), [
                'name' => 'مسودة تنقل',
                'outcome' => 'visit',
                'branch_id' => Branch::firstOrFail()->id,
                'academic_year_id' => \App\Models\AcademicYear::where('is_current', true)->firstOrFail()->id,
                'governorate' => 'الرياض',
                'area' => 'وسط الرياض',
                'stages' => ['kg'],
                'intent' => 'next',
            ])
            ->assertRedirect();

        return AdsCampaign::where('name', 'مسودة تنقل')->firstOrFail();
    }

    public function test_later_steps_without_a_draft_go_back_to_basics(): void
    {
        $this->actingAs($this->admin())
            ->get(route('campaigns.create', ['step' => 3]))
            ->assertRedirect(route('campaigns.create', ['step' => 1]));
    }

    public function test_a_locked_step_redirects_to_the_first_incomplete_one(): void
    {
        $draft = $this->draftWithBasics();

        $this->actingAs($this->admin())
            ->get(route('campaigns.create', ['step' => 4, 'campaign' => $draft->id]))
            ->assertRedirect(route('campaigns.create', ['step' => 2, 'campaign' => $draft->id]))
            ->assertSessionHas('sf_toast');
    }

    public function test_completed_steps_are_links_in_the_stepper(): void
    {
        $draft = $this->draftWithBasics();

        $this->actingAs($this->admin())
            ->get(route('campaigns.create', ['step' => 2, 'campaign' => $draft->id]))
            ->assertOk()
            ->assertSee('aria-current="step"', false)
            ->assertSee(route('campaigns.create', ['step' => 1, 'campaign' => $draft->id]), false)
            ->assertDontSee(route('campaigns.create', ['step' => 4, 'campaign' => $draft->id]), false)
            ->assertSee(__('messages.campaigns.wizard.state_not_started'));
    }

    public function test_resume_points_at_the_first_incomplete_step(): void
    {
        $draft = $this->draftWithBasics();
        $service = app(CampaignService::class);

        $this->assertSame(2, $service->nextStep($draft));

        $this->actingAs($this->admin())
            ->post(route('campaigns.step.store', ['step' => 2]), [
                'campaign_id' => $draft->id,
                'headline' => 'عنوان',
                'body' => 'نص',
                'cta' => 'book_visit',
                'intent' => 'next',
            ])
            ->assertRedirect(route('campaigns.create', ['step' => 3, 'campaign' => $draft->id]));

        $this->assertSame(3, $service->nextStep($draft->fresh()));

        $this->actingAs($this->admin())
            ->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee(route('campaigns.create', ['step' => 3, 'campaign' => $draft->id]), false);
    }

    public function test_going_back_to_a_completed_step_keeps_the_draft(): void
    {
        $draft = $this->draftWithBasics();

        $this->actingAs($this->admin())
            ->get(route('campaigns.create', ['step' => 1, 'campaign' => $draft->id]))
            ->assertOk()
            ->assertSee('value="'.$draft->id.'"', false)
            ->assertSee('مسودة تنقل');
    }
}
