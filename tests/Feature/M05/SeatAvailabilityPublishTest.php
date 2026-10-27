<?php

namespace Tests\Feature\M05;

use App\Models\Capacity;

/** حقول زرّ التقديم العام (المرجع «الموقع العام (مدارس سنتركس)» §6.2): نشر حالة التوفّر من مصفوفة M05. */
class SeatAvailabilityPublishTest extends M05TestCase
{
    public function test_publishes_availability_and_audits(): void
    {
        $cap = $this->capacity(['approved' => 30]);

        $this->actingAs($this->primaryAdmin())
            ->patch(route('seats.matrix.availability', $cap), ['availability' => 'limited'])
            ->assertRedirect()
            ->assertSessionHas('sf_toast');

        $this->assertSame('limited', $cap->fresh()->availability);
        $this->assertDatabaseHas('audit_logs', ['action' => 'capacity.availability_changed', 'entity_id' => (string) $cap->id, 'module' => 'M05']);
    }

    public function test_unpublishes_with_empty_value_and_audits(): void
    {
        $cap = $this->capacity(['approved' => 30, 'availability' => 'available']);

        $this->actingAs($this->primaryAdmin())
            ->patch(route('seats.matrix.availability', $cap), ['availability' => ''])
            ->assertRedirect();

        $this->assertNull($cap->fresh()->availability);
        $this->assertDatabaseHas('audit_logs', ['action' => 'capacity.availability_unpublished', 'entity_id' => (string) $cap->id]);
    }

    public function test_rejects_value_outside_locked_domain(): void
    {
        $cap = $this->capacity(['approved' => 30]);
        $original = $cap->availability;

        $bag = 'm05.availability_'.$cap->id;
        $this->actingAs($this->primaryAdmin())
            ->from(route('seats.index', ['tab' => 'capacity']))
            ->patch(route('seats.matrix.availability', $cap), ['availability' => 'sold_out'])
            ->assertRedirect()
            ->assertSessionHasErrors('availability', null, $bag);

        $this->assertSame($original, $cap->fresh()->availability);
    }

    public function test_matrix_renders_availability_select_with_published_value(): void
    {
        $cap = $this->capacity(['approved' => 30, 'availability' => 'full']);

        $this->actingAs($this->primaryAdmin())
            ->get(route('seats.index', ['tab' => 'capacity', 'year' => $cap->academic_year_id, 'stage' => 'primary']))
            ->assertOk()
            ->assertSee(__('messages.finder.availability.full'));
    }

    public function test_domain_constants_remain_locked(): void
    {
        $this->assertSame(['available', 'limited', 'full', 'waitlist'], Capacity::AVAILABILITIES);
    }
}
