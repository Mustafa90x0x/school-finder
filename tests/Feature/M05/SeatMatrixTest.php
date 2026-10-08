<?php

namespace Tests\Feature\M05;

use App\Services\SeatService;

/** M05 S01 مصفوفة المقاعد: المعادلة بالقائمين، وضع التحرير والحفظ دفعة، الصلاحية والنطاق، الـ API. */
class SeatMatrixTest extends M05TestCase
{
    public function test_registered_includes_continuing_and_new_from_admission(): void
    {
        $cap = $this->capacity(['approved' => 30, 'continuing' => 11]);
        $this->application($cap, ['status' => 'enrolled']);
        $this->application($cap); // حجز فعّال

        $this->assertSame(1, SeatService::newEnrolledFor($cap));
        $this->assertSame(12, SeatService::registeredFor($cap));
        $this->assertSame(1, SeatService::activeHoldsFor($cap));
        $this->assertSame(17, SeatService::availableFor($cap));
    }

    public function test_matrix_renders_groups_equation_and_rows_from_database(): void
    {
        $cap = $this->capacity(['grade' => 'KG-Probe', 'stage' => 'kg', 'approved' => 30, 'continuing' => 11]);
        $this->application($cap);

        $this->actingAs($this->primaryAdmin())
            ->get(route('seats.index', ['tab' => 'capacity', 'year' => $cap->academic_year_id, 'stage' => 'kg']))
            ->assertOk()
            ->assertSee('KG-Probe')
            ->assertSee(__('m05.matrix.enr_line', ['cont' => 11, 'new' => 0]))
            ->assertSee(__('m05.matrix.group_head', ['stage' => __('m05.stages.kg'), 'cap' => 30, 'reg' => 11, 'holds' => 1, 'free' => 18]))
            ->assertSee(__('m05.matrix.equation', ['free' => 18, 'cap' => 30, 'reg' => 11, 'holds' => 1]))
            ->assertSee(__('m05.matrix.edit'));
    }

    public function test_empty_and_filtered_empty_states(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get(route('seats.index', ['tab' => 'capacity', 'year' => $this->year()->id]))
            ->assertOk()
            ->assertSee(__('m05.state.nores_title'));
    }

    public function test_bulk_save_updates_capacity_and_audits(): void
    {
        $a = $this->capacity(['approved' => 10]);
        $b = $this->capacity(['approved' => 20]);

        $this->actingAs($this->primaryAdmin())
            ->patch(route('seats.matrix.update'), ['capacities' => [$a->id => 12, $b->id => 20]])
            ->assertRedirect()
            ->assertSessionHas('m05_matrix_saved');

        $this->assertSame(12, $a->fresh()->approved);
        $this->assertDatabaseHas('audit_logs', ['action' => 'capacity.changed', 'entity_id' => (string) $a->id, 'module' => 'M05']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'capacity.changed', 'entity_id' => (string) $b->id]);
    }

    public function test_bulk_save_refuses_below_minimum_and_changes_nothing(): void
    {
        $a = $this->capacity(['approved' => 10]);
        $b = $this->capacity(['approved' => 5, 'continuing' => 4]);
        $this->application($b);

        $this->actingAs($this->primaryAdmin())
            ->patch(route('seats.matrix.update'), ['capacities' => [$a->id => 15, $b->id => 4]])
            ->assertRedirect()
            ->assertSessionHasErrors(['capacities.'.$b->id], null, 'm05');

        $this->assertSame(10, $a->fresh()->approved);
        $this->assertSame(5, $b->fresh()->approved);
    }

    public function test_bulk_save_validates_input(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->patch(route('seats.matrix.update'), ['capacities' => ['x' => -1]])
            ->assertSessionHasErrors([], null, 'm05');
    }

    public function test_bulk_save_needs_record_permission(): void
    {
        $a = $this->capacity();
        $viewer = $this->member(['m05.screen']);

        $this->actingAs($viewer)->get(route('seats.index'))->assertOk()->assertSee(__('m05.why.no_record'));
        $this->actingAs($viewer)->patch(route('seats.matrix.update'), ['capacities' => [$a->id => 11]])->assertForbidden();
        $this->assertSame(10, $a->fresh()->approved);
    }

    public function test_bulk_save_refuses_out_of_scope_rows(): void
    {
        $other = $this->capacity(['branch_id' => $this->secondBranch()->id]);
        $user = $this->member(['m05.screen', 'm05.record'], [$this->branch()->id]);

        $this->actingAs($user)->patch(route('seats.matrix.update'), ['capacities' => [$other->id => 11]])->assertForbidden();
        $this->assertSame(10, $other->fresh()->approved);

        // ولا يظهر في مصفوفته.
        $this->actingAs($user)->get(route('seats.index', ['year' => $other->academic_year_id]))->assertOk()->assertDontSee($other->grade);
    }

    public function test_row_details_update_stage_and_continuing(): void
    {
        $cap = $this->capacity(['stage' => null]);

        $this->actingAs($this->primaryAdmin())
            ->patch(route('seats.capacities.update', $cap), ['approved' => 10, 'stage' => 'prep', 'continuing' => 3])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('prep', $cap->fresh()->stage);
        $this->assertSame(3, $cap->fresh()->continuing);
        $this->assertDatabaseHas('audit_logs', ['action' => 'capacity.profile_changed', 'entity_id' => (string) $cap->id]);
    }

    public function test_export_needs_export_permission_and_streams_csv(): void
    {
        $this->capacity(['grade' => 'Export-Probe']);

        $response = $this->actingAs($this->primaryAdmin())->get(route('seats.export', ['tab' => 'capacity']));
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Export-Probe', $response->streamedContent());

        $this->actingAs($this->member(['m05.screen']))->get(route('seats.export'))->assertForbidden();
    }

    public function test_api_matrix_and_bulk_update(): void
    {
        $cap = $this->capacity(['approved' => 8, 'continuing' => 2]);
        $this->application($cap);
        $h = $this->admin();

        $this->getJson('/api/v1/seats/matrix?academic_year_id='.$cap->academic_year_id, $h)
            ->assertOk()
            ->assertJsonPath('meta.equation', 'available = approved - (continuing + new_enrolled) - holds')
            ->assertJsonStructure(['data' => ['groups' => [['stage', 'rows' => [['capacity_id', 'continuing', 'new_enrolled', 'minimum', 'available']]]], 'totals']]);

        $this->patchJson('/api/v1/seats/matrix', ['capacities' => [$cap->id => 2]], $h)
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', \App\Exceptions\ErrorCode::CAPACITY_BELOW_COMMITTED);

        $this->patchJson('/api/v1/seats/matrix', ['capacities' => [$cap->id => 9]], $h)
            ->assertOk()->assertJsonPath('data.changed', 1);
        $this->assertSame(9, $cap->fresh()->approved);
    }

    public function test_api_bulk_update_denies_rival_rows(): void
    {
        $rival = $this->rivalTenant();
        $theirs = \App\Models\Capacity::create([
            'organization_id' => $rival['org']->id, 'branch_id' => $rival['branch']->id,
            'academic_year_id' => $rival['year']->id, 'grade' => 'R', 'approved' => 5,
        ]);

        $this->patchJson('/api/v1/seats/matrix', ['capacities' => [$theirs->id => 6]], $this->admin())->assertNotFound();
        $this->assertSame(5, $theirs->fresh()->approved);
    }
}
