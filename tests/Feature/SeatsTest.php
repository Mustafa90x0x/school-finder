<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Fee;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use App\Services\SeatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M05 المقاعد والرسوم — المعادلة، تعديل السعة، التسجيل، الرسوم، النطاق. */
class SeatsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function superAdmin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    /** فرصة على فرع/صف/عام معيّن (أول فرع افتراضياً). */
    private function makeLead(string $status = 'new', string $grade = 'الأول الابتدائي', ?int $branchId = null): Opportunity
    {
        $branch = $branchId ? Branch::findOrFail($branchId) : Branch::firstOrFail();
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        return Opportunity::create([
            'organization_id' => $branch->organization_id,
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'status' => $status,
            'grade' => $grade,
            'first_name' => 'مقعد',
            'last_name' => 'اختبار',
            'phone' => '0501112222',
            'source' => 'other',
            'created_by' => $this->superAdmin()->id,
            'updated_by' => $this->superAdmin()->id,
            'last_activity_at' => now(),
        ]);
    }

    /** سطر سعة لنفس فرع/صف/عام الفرصة (يصرّ على السعة المطلوبة مهما كان الـ seed). */
    private function makeCapacityFor(Opportunity $lead, int $approved = 100): Capacity
    {
        $capacity = Capacity::firstOrCreate(
            [
                'branch_id' => $lead->branch_id,
                'academic_year_id' => $lead->academic_year_id,
                'grade' => $lead->grade,
            ],
            [
                'organization_id' => $lead->organization_id,
                'approved' => $approved,
                'status' => 'active',
            ]
        );

        if ((int) $capacity->approved !== $approved) {
            $capacity->update(['approved' => $approved]);
        }

        return $capacity->fresh();
    }

    private function makeApplication(Opportunity $lead, string $status = 'decision', ?string $decision = 'accept'): Application
    {
        return Application::create([
            'organization_id' => $lead->organization_id,
            'opportunity_id' => $lead->id,
            'academic_year_id' => $lead->academic_year_id,
            'branch_id' => $lead->branch_id,
            'status' => $status,
            'grade' => $lead->grade,
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'english_name' => 'Seat Test',
            'birth_date' => '2018-01-01',
            'phone' => $lead->phone,
            'email' => 'seat' . $lead->id . '@example.test',
            'guardian_name' => 'ولي الأمر',
            'guardian_relation' => 'أب',
            'decision_type' => $decision,
            'decided_at' => $decision ? now()->subDay() : null,
            'decided_by' => $decision ? $this->superAdmin()->id : null,
            'seat_hold_until' => $decision === 'accept' ? now()->addDays(10) : null,
            'assigned_to' => $this->superAdmin()->id,
            'last_activity_at' => now(),
        ]);
    }

    public function test_guests_are_redirected_to_login_on_seats(): void
    {
        $this->get('/seats')->assertRedirect('/login');
    }

    public function test_super_admin_can_view_seats_index(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('seats.index'))
            ->assertOk()
            ->assertSee('M05', false)
            ->assertSee(__('messages.seats.tabs.capacity'))
            ->assertSee(__('messages.seats.tabs.fees'));
    }

    public function test_formula_counts_registered_and_active_holds(): void
    {
        $lead = $this->makeLead();
        $capacity = $this->makeCapacityFor($lead, 100);

        $this->makeApplication($this->makeLead('new', 'الأول الابتدائي', $lead->branch_id), 'enrolled', 'accept');
        $this->makeApplication($this->makeLead('new', 'الأول الابتدائي', $lead->branch_id), 'decision', 'accept');

        $this->assertSame(1, SeatService::registeredFor($capacity));
        $this->assertSame(1, SeatService::activeHoldsFor($capacity));
        $this->assertSame(2, SeatService::committedFor($capacity));
        $this->assertSame(98, SeatService::availableFor($capacity));
    }

    public function test_expired_hold_is_not_counted_as_active(): void
    {
        $lead = $this->makeLead();
        $capacity = $this->makeCapacityFor($lead, 100);
        $application = $this->makeApplication($lead, 'decision', 'accept');
        $application->update(['seat_hold_until' => now()->subDay()]);

        $this->assertSame(0, SeatService::activeHoldsFor($capacity));
        $this->assertSame(100, SeatService::availableFor($capacity));
    }

    public function test_capacity_update_audits_change(): void
    {
        $this->actingAs($this->superAdmin());
        $lead = $this->makeLead();
        $capacity = $this->makeCapacityFor($lead, 100);

        $this->patch(route('seats.capacities.update', $capacity), ['approved' => 120])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame(120, $capacity->fresh()->approved);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'capacity.changed',
            'module' => 'M05',
            'entity_type' => $capacity->getMorphClass(),
            'entity_id' => (string) $capacity->id,
        ]);
    }

    public function test_capacity_cannot_go_below_committed_without_exception(): void
    {
        $this->actingAs($this->superAdmin());
        $lead = $this->makeLead();
        $capacity = $this->makeCapacityFor($lead, 100);

        $this->makeApplication($this->makeLead('new', 'الأول الابتدائي', $lead->branch_id), 'enrolled', 'accept');
        $this->makeApplication($this->makeLead('new', 'الأول الابتدائي', $lead->branch_id), 'decision', 'accept');

        $this->patch(route('seats.capacities.update', $capacity), ['approved' => 1])
            ->assertRedirect()
            ->assertSessionHasErrors('approved');

        $this->assertSame(100, $capacity->fresh()->approved);
    }

    public function test_capacity_reduction_allowed_with_documented_exception(): void
    {
        $this->actingAs($this->superAdmin());
        $lead = $this->makeLead();
        $capacity = $this->makeCapacityFor($lead, 100);

        $this->makeApplication($this->makeLead('new', 'الأول الابتدائي', $lead->branch_id), 'enrolled', 'accept');

        $this->patch(route('seats.capacities.update', $capacity), [
            'approved' => 0,
            'exception_note' => 'فائض طاقة واحتياج عملاء أعلى كثافة.',
        ])->assertRedirect()->assertSessionHas('sf_toast');

        $this->assertSame(0, $capacity->fresh()->approved);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'capacity.changed_exception',
            'module' => 'M05',
        ]);
    }

    public function test_register_converts_decision_to_enrolled_with_number(): void
    {
        $lead = $this->makeLead();
        $application = $this->makeApplication($lead, 'decision', 'accept');

        $this->actingAs($this->superAdmin())
            ->post(route('applications.register', $application))
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $application->refresh();

        $this->assertSame('enrolled', $application->status);
        $this->assertNotNull($application->registration_number);
        $this->assertStringStartsWith('SF-' . now()->format('Y') . '-', $application->registration_number);
        $this->assertNull($application->seat_hold_until);
        $this->assertSame('enrolled', $lead->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'seat.registered',
            'module' => 'M05',
        ]);
    }

    public function test_register_requires_accept_decision(): void
    {
        $lead = $this->makeLead();
        $application = $this->makeApplication($lead, 'decision', 'waitlist');

        $this->actingAs($this->superAdmin())
            ->post(route('applications.register', $application))
            ->assertRedirect()
            ->assertSessionHasErrors('registration');

        $this->assertSame('decision', $application->fresh()->status);
    }

    public function test_register_blocked_when_capacity_is_full(): void
    {
        $lead = $this->makeLead();
        $capacity = $this->makeCapacityFor($lead, 1);

        $this->makeApplication($this->makeLead('new', 'الأول الابتدائي', $lead->branch_id), 'enrolled', 'accept');
        $application = $this->makeApplication($this->makeLead('new', 'الأول الابتدائي', $lead->branch_id), 'decision', 'accept');

        $this->assertSame(-1, SeatService::availableFor($capacity));

        $this->actingAs($this->superAdmin())
            ->post(route('applications.register', $application))
            ->assertRedirect()
            ->assertSessionHasErrors('registration');

        $this->assertSame('decision', $application->fresh()->status);
    }

    public function test_fee_can_be_created_and_audited(): void
    {
        $branch = Branch::firstOrFail();
        $year = AcademicYear::where('is_current', true)->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->post(route('seats.fees.store'), [
                'branch_id' => $branch->id,
                'academic_year_id' => $year->id,
                'name' => 'رسم النقل المدرسي',
                'kind' => 'installment',
                'amount' => 250.50,
                'notes' => 'اختياري',
            ])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $fee = Fee::where('name', 'رسم النقل المدرسي')->firstOrFail();
        $this->assertSame('installment', $fee->kind);
        $this->assertSame(250.50, (float) $fee->amount);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'fee.created',
            'module' => 'M05',
        ]);
    }

    public function test_expire_overdue_holds_releases_seats_with_audit(): void
    {
        $lead = $this->makeLead();
        $capacity = $this->makeCapacityFor($lead, 100);
        $application = $this->makeApplication($lead, 'decision', 'accept');
        $application->update(['seat_hold_until' => now()->subDay()]);

        // الحجز المنتهي لا يُحتسب في الحجوزات الفعّالة — عاد المقعد تلقائياً.
        $this->assertSame(0, SeatService::activeHoldsFor($capacity));
        $this->assertSame(100, SeatService::availableFor($capacity));

        $expired = app(SeatService::class)->expireOverdueHolds();

        $this->assertSame(1, $expired);
        $this->assertNotNull($application->fresh()->hold_expired_at);
        $this->assertSame('decision', $application->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'seat.hold_expired',
            'module' => 'M05',
        ]);
    }

    public function test_seats_actions_denied_to_user_of_another_organization(): void
    {
        $otherOrg = Organization::create([
            'name' => 'منظمة أخرى',
            'slug' => 'other-seats-' . str()->random(6),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);

        $otherUser = User::factory()->create([
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);

        $capacity = Capacity::firstOrFail();
        $application = Application::firstOrFail();

        $this->actingAs($otherUser)
            ->patch(route('seats.capacities.update', $capacity), ['approved' => 10])
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post(route('applications.register', $application))
            ->assertStatus(403);

        $this->actingAs($otherUser)
            ->post(route('seats.fees.store'), [
                'branch_id' => $capacity->branch_id,
                'academic_year_id' => $capacity->academic_year_id,
                'name' => 'x',
                'kind' => 'admission',
                'amount' => 1,
            ])->assertStatus(403);
    }
}