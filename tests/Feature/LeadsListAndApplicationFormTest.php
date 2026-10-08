<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M02 — تصميم «العملاء المحتملون» (S01) وتبويب «التقديم» في ملف العميل (S06):
 * المرشحات، العرض السريع، الإجراءات الجماعية، التصدير بإذن مستقل، والنموذج الموحد.
 */
class LeadsListAndApplicationFormTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function limited(): User
    {
        return User::where('email', env('SF_LIMITED_EMAIL', 'admissions@example.test'))->firstOrFail();
    }

    private function freshLead(array $overrides = []): Opportunity
    {
        $admin = $this->admin();

        return Opportunity::create(array_merge([
            'organization_id' => $admin->organization_id,
            'branch_id' => Branch::firstOrFail()->id,
            'academic_year_id' => AcademicYear::where('is_current', true)->firstOrFail()->id,
            'grade' => 'KG2',
            'first_name' => 'يوسف',
            'last_name' => 'أحمد',
            'phone' => '01001234567',
            'guardian_name' => 'سارة محمود',
            'guardian_relation' => 'أم',
            'source' => 'whatsapp',
            'status' => 'contacted',
            'last_activity_at' => now()->addMinute(),
        ], $overrides));
    }

    public function test_list_shows_design_columns_count_and_range(): void
    {
        $lead = $this->freshLead();
        $total = Opportunity::count();

        $this->actingAs($this->admin())
            ->get(route('leads.index'))
            ->assertOk()
            ->assertSee(__('messages.leads.list.col_guardian_child'))
            ->assertSee(__('messages.leads.list.col_next'))
            ->assertSee('سارة محمود')
            ->assertSee(__('messages.leads.list.child_line', ['name' => 'يوسف']))
            ->assertSee(__('messages.leads.list.count', ['count' => $total]))
            ->assertSee(__('messages.leads.list.range', ['from' => 1, 'to' => min(8, $total), 'total' => $total]))
            ->assertSee(__('messages.leads.list.unassigned'))
            ->assertDontSee(__('messages.leads.kpi_total'));
    }

    public function test_quick_view_opens_inside_the_list(): void
    {
        $lead = $this->freshLead();

        $this->actingAs($this->admin())
            ->get(route('leads.index', ['preview' => $lead->id]))
            ->assertOk()
            ->assertSee(__('messages.leads.list.quick_view'))
            ->assertSee($lead->reference)
            ->assertSee(__('messages.leads.guardian_female'))
            ->assertSee(__('messages.leads.list.open_full'))
            ->assertSee(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']), false);
    }

    public function test_unassigned_filter_and_overdue_next_action(): void
    {
        $assignee = $this->admin();
        $this->freshLead(['guardian_name' => 'مسند له', 'assigned_to' => $assignee->id]);
        $this->freshLead(['guardian_name' => 'متأخر المتابعة', 'next_follow_up_at' => now()->subDays(2)]);

        $this->actingAs($this->admin())
            ->get(route('leads.index', ['assignee' => 'none']))
            ->assertOk()
            ->assertDontSee('مسند له')
            ->assertSee('متأخر المتابعة')
            ->assertSee(__('messages.leads.next.follow_up_late', ['days' => 2]));
    }

    public function test_bulk_assign_and_follow_up(): void
    {
        $a = $this->freshLead();
        $b = $this->freshLead(['guardian_name' => 'ثانٍ']);
        $member = $this->limited();

        $this->actingAs($this->admin())
            ->post(route('leads.bulk'), ['action' => 'assign', 'ids' => [$a->id, $b->id], 'assigned_to' => $member->id])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame($member->id, $a->fresh()->assigned_to);
        $this->assertSame($member->id, $b->fresh()->assigned_to);

        $date = now()->addDays(3)->format('Y-m-d');
        $this->post(route('leads.bulk'), ['action' => 'followup', 'ids' => [$a->id], 'follow_up_at' => $date])
            ->assertRedirect();

        $this->assertSame($date, $a->fresh()->next_follow_up_at->format('Y-m-d'));

        $this->post(route('leads.bulk'), ['action' => 'assign', 'ids' => [$a->id]])
            ->assertSessionHasErrors('assigned_to');
    }

    public function test_export_is_a_separate_permission_and_is_audited(): void
    {
        $this->actingAs($this->limited())
            ->get(route('leads.export'))
            ->assertForbidden();

        $lead = $this->freshLead();
        $response = $this->actingAs($this->admin())->get(route('leads.export', ['ids' => [$lead->id]]));
        $response->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('سارة محمود', $csv);
        $this->assertStringContainsString($lead->reference, $csv);
        $this->assertDatabaseHas('audit_logs', ['action' => 'leads.exported', 'module' => 'M02']);
    }

    public function test_application_tab_shows_unified_form_prefilled_from_lead(): void
    {
        $lead = $this->freshLead();

        $this->actingAs($this->admin())
            ->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']))
            ->assertOk()
            ->assertSee(__('messages.applications.form.title'))
            ->assertSee(__('messages.applications.form.unsaved'))
            ->assertSee(__('messages.applications.form.from_lead'))
            ->assertSee(__('messages.applications.form.ref_hint'))
            ->assertSee($lead->reference)
            ->assertSee('value="يوسف"', false)
            ->assertSee(route('leads.application.save', $lead), false);
    }

    public function test_year_is_required_before_the_first_save(): void
    {
        $lead = $this->freshLead();

        $this->actingAs($this->admin())
            ->from(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']))
            ->post(route('leads.application.save', $lead), [
                'intent' => 'draft',
                'branch_id' => $lead->branch_id, 'grade' => 'KG2',
                'first_name' => 'يوسف', 'guardian_name' => 'سارة محمود', 'phone' => '01001234567',
            ])
            ->assertSessionHasErrors('academic_year_id');

        $this->assertSame(0, Application::where('opportunity_id', $lead->id)->count());
    }

    public function test_draft_saves_in_lead_file_and_submit_enforces_before_send_fields(): void
    {
        $lead = $this->freshLead();
        $year = AcademicYear::where('is_current', true)->firstOrFail();
        $base = [
            'branch_id' => $lead->branch_id, 'grade' => 'KG2', 'academic_year_id' => $year->id,
            'first_name' => 'يوسف', 'guardian_name' => 'سارة محمود', 'phone' => '01001234567',
        ];

        // مسودة: «مطلوب قبل الإرسال» لا يُفرض، ويبقى المستخدم في ملف العميل.
        $this->actingAs($this->admin())
            ->post(route('leads.application.save', $lead), [...$base, 'intent' => 'draft', 'guardian_relation' => ''])
            ->assertRedirect(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']))
            ->assertSessionHas('sf_toast');

        $draft = Application::where('opportunity_id', $lead->id)->sole();
        $this->assertSame('draft', $draft->status);

        $this->get(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']))
            ->assertOk()
            ->assertSee($draft->reference)
            ->assertSee(__('messages.applications.form.draft_chip'));

        // الإرسال يفرض الاسم القانوني وتاريخ الميلاد وصلة القرابة.
        $this->post(route('leads.application.save', $lead), [...$base, 'intent' => 'submit', 'application_id' => $draft->id])
            ->assertSessionHasErrors(['last_name', 'birth_date', 'guardian_relation']);
        $this->assertSame('draft', $draft->fresh()->status);

        $this->post(route('leads.application.save', $lead), [
            ...$base, 'intent' => 'submit', 'application_id' => $draft->id,
            'last_name' => 'أحمد علي', 'birth_date' => now()->subYears(5)->format('Y-m-d'), 'guardian_relation' => 'أم',
        ])->assertRedirect(route('leads.show', ['opportunity' => $lead, 'tab' => 'application']));

        $this->assertSame(1, Application::where('opportunity_id', $lead->id)->count());
        $this->assertSame('submitted', $draft->fresh()->status);
        $this->assertSame('أحمد علي', $draft->fresh()->last_name);
    }

    public function test_lead_file_header_facts_and_task_modal(): void
    {
        $lead = $this->freshLead();

        $this->actingAs($this->admin())
            ->get(route('leads.show', $lead))
            ->assertOk()
            ->assertSee(__('messages.leads.file.back'))
            ->assertSee(__('messages.leads.file.f_grade_branch'))
            ->assertSee(__('messages.leads.file.f_next'))
            ->assertSee(__('messages.leads.file.create_task'))
            ->assertSee(__('messages.leads.outcome.label', ['label' => __('messages.leads.outcome.open')]))
            ->assertSee($lead->reference);
    }
}
