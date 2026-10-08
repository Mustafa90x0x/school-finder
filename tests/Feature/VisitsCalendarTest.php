<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\OrganizationSetting;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * M03 — تقويم «الزيارات والمواعيد» حسب التصميم: أسبوع بأيام العمل وساعاتها، السعة،
 * أيام إيقاف الحجز، حالات مكتوبة (محجوزة · مؤكدة · تمت · لم يحضر · ملغاة)، حجز وتأكيد وتصدير.
 */
class VisitsCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Carbon $monday;

    protected function setUp(): void
    {
        parent::setUp();
        // أسبوع بعيد عن بيانات العرض التجريبية حتى تكون الخلايا محسوبة.
        $this->monday = now()->addWeeks(6)->startOfWeek(Carbon::SUNDAY)->addDay()->startOfDay();
    }

    private function admin(): User
    {
        return User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
    }

    private function limited(): User
    {
        return User::where('email', env('SF_LIMITED_EMAIL', 'admissions@example.test'))->firstOrFail();
    }

    private function lead(string $guardian): Opportunity
    {
        $branch = Branch::firstOrFail();

        return Opportunity::create([
            'organization_id' => $branch->organization_id,
            'branch_id' => $branch->id,
            'academic_year_id' => AcademicYear::where('is_current', true)->firstOrFail()->id,
            'status' => 'contacted',
            'grade' => 'KG2',
            'first_name' => 'طفل',
            'last_name' => 'اختبار',
            'guardian_name' => $guardian,
            'phone' => '0100000000',
            'source' => 'other',
            'last_activity_at' => now(),
        ]);
    }

    private function visit(string $guardian, Carbon $at, array $extra = []): Visit
    {
        $lead = $this->lead($guardian);

        return Visit::create(array_merge([
            'organization_id' => $lead->organization_id,
            'opportunity_id' => $lead->id,
            'branch_id' => $lead->branch_id,
            'type' => 'school_visit',
            'scheduled_at' => $at,
            'duration_minutes' => 45,
            'responsible_id' => $this->admin()->id,
            'status' => 'scheduled',
            'result' => 'pending',
        ], $extra));
    }

    private function setting(string $group, string $key, $value): void
    {
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->admin()->organization_id, 'key' => $key],
            ['group' => $group, 'value' => $value, 'is_default' => false],
        );
    }

    private function week(array $q = [])
    {
        return $this->actingAs($this->admin())
            ->get(route('visits.index', array_merge(['tab' => 'calendar', 'date' => $this->monday->format('Y-m-d')], $q)));
    }

    public function test_week_shows_work_days_hours_and_written_statuses(): void
    {
        $this->visit('دينا فهمي', $this->monday->copy()->setTime(9, 30), ['status' => 'completed', 'result' => 'attended']);
        $this->visit('أحمد عبد الرحيم', $this->monday->copy()->setTime(9, 0), ['type' => 'scheduled_call', 'confirmed_at' => now()]);
        $this->visit('نادر توفيق', $this->monday->copy()->addDay()->setTime(11, 0));
        $this->visit('سها كمال', $this->monday->copy()->addDays(2)->setTime(12, 0), ['status' => 'cancelled']);
        $this->visit('ولي غائب', $this->monday->copy()->addDays(2)->setTime(13, 0), ['status' => 'completed', 'result' => 'no_show']);

        $this->week()
            ->assertOk()
            ->assertSee(__('messages.visits.book.button'))
            ->assertSee(__('messages.visits.calendar.legend_note'))
            ->assertSee('دينا فهمي')->assertSee(__('messages.visits.display.done'))
            ->assertSee('أحمد عبد الرحيم')->assertSee(__('messages.visits.types.scheduled_call'))->assertSee(__('messages.visits.display.confirmed'))
            ->assertSee('نادر توفيق')->assertSee(__('messages.visits.display.booked'))
            ->assertSee('سها كمال')->assertSee('sf-appt-cancelled', false)
            ->assertSee(__('messages.visits.display.no_show'))
            ->assertSee('09:00')
            ->assertSee($this->monday->translatedFormat('l'))
            ->assertDontSee($this->monday->copy()->addDays(4)->translatedFormat('l').'</span>', false) // الجمعة ليست يوم عمل
            ->assertSee(__('messages.visits.calendar.tz_label', ['city' => __('messages.visits.tz')['Asia/Riyadh'], 'gmt' => 'GMT+3']));
    }

    public function test_capacity_appears_once_duration_is_adopted(): void
    {
        $this->visit('سعة', $this->monday->copy()->setTime(10, 0));

        $this->week()->assertSee(__('messages.visits.calendar.booked_only', ['count' => 1]));

        $this->setting('s05', 'appointment_duration_min', 60);
        // ساعات العمل المعتمدة في البيانات التجريبية 06:30-14:30 = 8 مواعيد بساعة.
        $this->week()->assertSee(__('messages.visits.calendar.capacity', ['booked' => 1, 'cap' => 8]));
    }

    public function test_closed_date_stops_booking_and_shows_in_the_column(): void
    {
        $closed = $this->monday->copy()->addDays(3); // الخميس
        $this->setting('s05', 'closed_dates', $closed->format('Y-m-d'));

        $this->week()
            ->assertSee(__('messages.visits.calendar.closed'))
            ->assertSee(__('messages.visits.calendar.closed_title'))
            ->assertSee(__('messages.visits.calendar.closed_hint'));

        $lead = $this->lead('محجوب');
        $this->actingAs($this->admin())
            ->post(route('visits.store'), ['opportunity_id' => $lead->id, 'scheduled_at' => $closed->copy()->setTime(10, 0)->format('Y-m-d H:i'), 'return' => 'calendar'])
            ->assertSessionHasErrors(['scheduled_at', 'visit_form']);

        $this->assertSame(0, Visit::where('opportunity_id', $lead->id)->count());
    }

    public function test_booking_from_calendar_keeps_type_and_returns_to_the_calendar(): void
    {
        $lead = $this->lead('حاجز');
        $at = $this->monday->copy()->setTime(10, 30);

        $this->actingAs($this->admin())
            ->post(route('visits.store'), [
                'opportunity_id' => $lead->id, 'scheduled_at' => $at->format('Y-m-d\TH:i'),
                'type' => 'video_call', 'return' => 'calendar', 'return_view' => 'day',
            ])
            ->assertRedirect(route('visits.index', ['tab' => 'calendar', 'view' => 'day', 'date' => $at->format('Y-m-d')]));

        $this->assertSame('video_call', Visit::where('opportunity_id', $lead->id)->sole()->type);
    }

    public function test_confirm_moves_booked_to_confirmed_once_and_is_audited(): void
    {
        $visit = $this->visit('مؤكد', $this->monday->copy()->setTime(9, 0));
        $this->assertSame('booked', $visit->display_status);

        $this->actingAs($this->admin())->patch(route('visits.confirm', $visit))->assertRedirect()->assertSessionHas('sf_toast');
        $this->assertSame('confirmed', $visit->fresh()->display_status);
        $this->assertSame('scheduled', $visit->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'visit.confirmed', 'module' => 'M03']);

        $this->patch(route('visits.confirm', $visit))->assertSessionHasErrors('status');
    }

    public function test_no_show_from_the_dialog_returns_back(): void
    {
        $visit = $this->visit('غائب', $this->monday->copy()->setTime(9, 0));

        $this->actingAs($this->admin())
            ->from(route('visits.index', ['date' => $this->monday->format('Y-m-d')]))
            ->patch(route('visits.complete', $visit), ['result' => 'no_show', 'return' => 'back'])
            ->assertRedirect(route('visits.index', ['date' => $this->monday->format('Y-m-d')]));

        $this->assertSame('no_show', $visit->fresh()->display_status);
    }

    public function test_status_and_type_filters(): void
    {
        $this->visit('مؤكدة فقط', $this->monday->copy()->setTime(9, 0), ['confirmed_at' => now()]);
        $this->visit('محجوزة فقط', $this->monday->copy()->setTime(10, 0), ['type' => 'scheduled_call']);

        // الأسماء تظهر أيضاً في قائمة «حجز موعد»، فالفحص على بطاقات التقويم نفسها.
        $card = fn (string $name) => '<span class="sf-appt-name">'.$name.'</span>';
        $this->week(['status' => 'confirmed'])->assertSee($card('مؤكدة فقط'), false)->assertDontSee($card('محجوزة فقط'), false);
        $this->week(['type' => 'scheduled_call'])->assertSee($card('محجوزة فقط'), false)->assertDontSee($card('مؤكدة فقط'), false);
    }

    public function test_day_and_month_views_render(): void
    {
        $this->visit('يوم وشهر', $this->monday->copy()->setTime(11, 0));

        $this->week(['view' => 'day'])->assertOk()->assertSee('يوم وشهر')->assertSee($this->monday->translatedFormat('l j F Y'));
        $this->week(['view' => 'month'])->assertOk()->assertSee('يوم وشهر')->assertSee($this->monday->translatedFormat('F Y'));
    }

    public function test_export_needs_its_own_permission_and_is_audited(): void
    {
        $this->actingAs($this->limited())->get(route('visits.export'))->assertForbidden();

        $this->visit('مصدَّر', $this->monday->copy()->setTime(9, 0));
        $response = $this->actingAs($this->admin())->get(route('visits.export', ['date' => $this->monday->format('Y-m-d')]));
        $response->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('مصدَّر', $csv);
        $this->assertDatabaseHas('audit_logs', ['action' => 'visits.exported', 'module' => 'M03']);
    }
}
