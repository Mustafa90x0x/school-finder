<?php

namespace Tests\Feature\m04;

use App\Models\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M04 — الشاشات التسع (لوحة التصميم ص 6، 16–23): عرض البيانات الحقيقية، الحالات المشتقة، والمرشحات. */
class AdmissionScreensTest extends TestCase
{
    use M04Fixtures;
    use RefreshDatabase;

    protected $seed = true;

    public function test_all_applications_list_shows_stage_views_columns_and_row_actions(): void
    {
        $ready = $this->m04App(['status' => 'docs_review']);
        $needs = $this->m04App(['status' => 'submitted'], [[true, 'missing']]);

        $this->actingAs($this->m04Admin())->get(route('applications.index'))
            ->assertOk()
            ->assertSee(__('m04.stage.ready_for_eval'))
            ->assertSee(__('m04.stage.initial_review'))
            ->assertSee(__('m04.list.col_decision_enrollment'))
            ->assertSee(__('m04.list.col_owner_next'))
            ->assertSee(__('m04.actions.send_eval'))
            ->assertSee(route('applications.m04.send_eval', $ready), false)
            ->assertSee(__('m04.list.gaps_note'))
            ->assertSee($needs->reference);

        $this->get(route('applications.index', ['stage' => 'ready_for_eval']))
            ->assertOk()->assertSee($ready->reference)->assertDontSee($needs->reference);
        $this->get(route('applications.index', ['stage' => 'needs_completion']))
            ->assertOk()->assertSee($needs->reference)->assertDontSee($ready->reference);
        $this->get(route('applications.index', ['stage' => 'bogus']))->assertRedirect();
    }

    public function test_list_send_to_eval_is_disabled_with_reason_when_not_ready(): void
    {
        $this->m04App(['status' => 'submitted'], [[true, 'missing']]);

        $this->actingAs($this->m04Admin())->get(route('applications.index', ['stage' => 'needs_completion']))
            ->assertOk()
            ->assertSee(__('m04.actions.blocked'))
            ->assertSee(__('m04.why.app_not_ready_for_eval', ['stage' => __('m04.stage.needs_completion')]));
    }

    public function test_four_queues_render_with_their_views_and_counts(): void
    {
        $this->m04App(['status' => 'docs_review'], [[true, 'submitted']]);
        $this->m04ReadyForDecision();
        $eval = $this->m04App(['status' => 'evaluation']);
        $this->m04Record($eval, 'parent_interview');
        $accepted = $this->m04ReadyForDecision(['decision_type' => 'accept', 'seat_hold_until' => now()->addDays(5), 'decided_at' => now()]);

        $admin = $this->m04Admin();
        $this->actingAs($admin)->get(route('applications.index', ['tab' => 'documents']))
            ->assertOk()->assertSee(__('m04.docs_queue.views.review'))->assertSee(__('m04.docs_queue.matrix_title'));
        $this->get(route('applications.index', ['tab' => 'interviews']))
            ->assertOk()->assertSee(__('m04.assess_queue.views.wait'))->assertSee(__('m04.assess_queue.components_title'))
            ->assertSee(__('m04.components.readiness'));
        $this->get(route('applications.index', ['tab' => 'decisions']))
            ->assertOk()->assertSee(__('m04.decisions_queue.views.issued'))->assertSee(__('m04.actions.accept'));
        $this->get(route('applications.index', ['tab' => 'enrolled']))
            ->assertOk()->assertSee($accepted->reference)->assertSee(__('m04.enroll_queue.capacity_title'))
            ->assertSee(__('m04.hold.active'));
    }

    public function test_queue_views_filter_rows(): void
    {
        $pending = $this->m04App(['status' => 'docs_review'], [[true, 'submitted']]);
        $missing = $this->m04App(['status' => 'docs_review'], [[true, 'missing']]);

        $this->actingAs($this->m04Admin())->get(route('applications.index', ['tab' => 'documents', 'view' => 'review']))
            ->assertOk()->assertSee($pending->reference)->assertDontSee($missing->reference);
        $this->get(route('applications.index', ['tab' => 'documents', 'view' => 'await']))
            ->assertOk()->assertSee($missing->reference)->assertDontSee($pending->reference);
    }

    public function test_application_file_tabs_render_real_data(): void
    {
        $app = $this->m04ReadyForDecision(['decision_type' => 'accept', 'seat_hold_until' => now()->addDays(5), 'decided_at' => now()]);
        $admin = $this->m04Admin();

        $this->actingAs($admin)->get(route('applications.show', $app))
            ->assertOk()
            ->assertSee($app->reference)
            ->assertSee(__('m04.file.official_title'))
            ->assertSee(__('m04.file.path_title'))
            ->assertSee(__('m04.file.policy_version'))
            ->assertSee(__('m04.file.open_lead'));

        $this->get(route('applications.show', ['application' => $app, 'tab' => 'documents']))
            ->assertOk()->assertSee(__('m04.file.review_title'))->assertSee(__('m04.file.completion_title'));

        $this->get(route('applications.show', ['application' => $app, 'tab' => 'evaluation']))
            ->assertOk()->assertSee(__('m04.components.readiness'))->assertSee(__('m04.file.impact_title'));

        $this->get(route('applications.show', ['application' => $app, 'tab' => 'decision']))
            ->assertOk()
            ->assertSee(__('m04.file.decision_title'))
            ->assertSee(__('m04.hold.active'))
            ->assertSee(__('m04.file.e_fees_value'))
            ->assertSee(AppHelpers::holdNo($app));
    }

    public function test_out_of_scope_branch_user_cannot_open_file_or_see_rows(): void
    {
        $admin = $this->m04Admin();
        $branches = \App\Models\Branch::where('organization_id', $admin->organization_id)->orderBy('id')->get();
        $app = $this->m04App([], null, $branches[1]);
        $user = $this->m04User(['m04.screen', 'm04.record'], [$branches[0]->id]);

        $this->actingAs($user)->get(route('applications.show', $app))->assertStatus(403);
        $this->get(route('applications.index', ['tab' => 'documents', 'view' => 'all']))->assertOk()->assertDontSee($app->reference);
    }
}

/** أداة صغيرة لتكرار رقم الحجز في الاختبار. */
final class AppHelpers
{
    public static function holdNo(Application $app): string
    {
        return \App\Services\M04\AdmissionState::holdNumber($app->fresh());
    }
}
