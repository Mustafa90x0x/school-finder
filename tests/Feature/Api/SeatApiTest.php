<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\Application;
use App\Models\Capacity;
use App\Models\Fee;
use App\Models\OrganizationSetting;
use App\Services\SeatService;

/**
 * M05 — المقاعد والرسوم عبر الـ API.
 *
 * جوهر هذا الملف ليس الشكل بل المعادلة:
 *
 *     available = approved − registered − active_holds
 *
 * وهي معادلة واحدة لها مرجع واحد (SeatService). الاختبار يبني
 * حالة معلومة (معتمدة، مسجّل، حجز) ثم يقارن الرقم الذي تعيده
 * الواجهة بالرقم المحسوب مباشرةً — لا برقم مكتوب في الاختبار،
 * فأي انفصال بين تقرير المقاعد وسجلّها يظهر هنا.
 */
class SeatApiTest extends ApiTestCase
{
    /* ------------------------------------------------------------------ */
    /* السعة */
    /* ------------------------------------------------------------------ */

    public function test_the_capacity_tab_carries_the_equation_and_its_totals(): void
    {
        $this->getJson('/api/v1/seats', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.tab', 'capacity')
            ->assertJsonPath('meta.equation', 'available = approved - registered - holds')
            ->assertJsonStructure([
                'data' => [[
                    'id', 'grade', 'approved', 'registered', 'holds',
                    'committed', 'available', 'is_exhausted', 'is_overcommitted',
                    'branch', 'academic_year',
                ]],
                'meta' => [
                    'tab',
                    'totals' => [
                        'rows', 'approved', 'registered', 'holds',
                        'committed', 'available', 'overcommitted_rows',
                    ],
                ],
            ]);
    }

    public function test_totals_cover_the_whole_filtered_scope_not_only_the_page(): void
    {
        // المجموع الذي يتبع الصفحة يجعل الرقم يقفز مع كل ترقيم،
        // والعميل يعامله كإجمالي المؤسسة.
        $all = $this->getJson('/api/v1/seats', $this->admin())
            ->assertOk()->json('meta.totals.approved');

        $paged = $this->getJson('/api/v1/seats?per_page=1', $this->admin())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->json('meta.totals.approved');

        $this->assertSame($all, $paged);
    }

    public function test_the_equation_holds_for_every_row_and_the_totals(): void
    {
        $data = $this->getJson('/api/v1/seats', $this->admin())
            ->assertOk()->json('data');

        $sumApproved = 0;
        $sumAvailable = 0;

        foreach ($data as $row) {
            $this->assertSame(
                $row['approved'] - $row['registered'] - $row['holds'],
                $row['available'],
                "معادلة السعة خاطئة في الصف {$row['id']}",
            );
            $this->assertSame(
                $row['registered'] + $row['holds'],
                $row['committed'],
            );

            $sumApproved += $row['approved'];
            $sumAvailable += $row['available'];
        }

        $totals = $this->getJson('/api/v1/seats', $this->admin())
            ->assertOk()->json('meta.totals');

        $this->assertSame($sumApproved, $totals['approved']);
        $this->assertSame($sumAvailable, $totals['available']);
    }

    public function test_a_hold_counts_toward_the_equation_but_a_rejection_does_not(): void
    {
        // الطلب المقبول يحجز مقعداً؛ المرفوض أو المسحوب لا يحجز
        // ولو ترك تاريخ حجز مستقبلياً. الفارق بين «حجز» و«أي صف
        // له تاريخ حجز» هو بالضبط ما تفصله المعادلة.
        $branch = $this->branch();
        $year = $this->year();
        $grade = 'صف-معادلة-'.random_int(1000, 9999);

        $capacity = $this->makeCapacity($branch->id, $year->id, $grade, approved: 10);

        $held = $this->makeApplication($grade, $branch->id, $year->id, 'decision', 'accept', now()->addDays(5));
        $notHeld = $this->makeApplication($grade, $branch->id, $year->id, 'withdrawn', null, now()->addDays(5));

        $row = $this->capacityRow($capacity->id);

        $this->assertSame(1, $row['holds'], 'قرار القبول وحده يُعدّ حجزاً.');
        $this->assertSame(0, $row['registered']);
        $this->assertSame(10 - 1, $row['available']);

        $this->assertNotNull($notHeld->seat_hold_until, 'الطلب المسحوب يحمل تاريخ حجز لكنه ليس حجزاً.');

        $this->assertSame(1, SeatService::activeHoldsFor($capacity));
    }

    public function test_an_enrolled_application_stops_counting_as_a_hold(): void
    {
        // المقعد يُستهلك مرة واحدة: المقبول ثم المسجّل يخرج من
        // عدّاد الحجوزات بحكم الحالة. لو احتُسب مرتين لنقص
        // المقعد مرتين.
        $branch = $this->branch();
        $year = $this->year();
        $grade = 'صف-تسجيل-'.random_int(1000, 9999);

        $capacity = $this->makeCapacity($branch->id, $year->id, $grade, approved: 10);

        $this->makeApplication($grade, $branch->id, $year->id, 'enrolled', 'accept', null);

        $row = $this->capacityRow($capacity->id);

        $this->assertSame(0, $row['holds'], 'المسجّل ليس حجزاً.');
        $this->assertSame(1, $row['registered']);
        $this->assertSame(9, $row['available']);
    }

    /* ------------------------------------------------------------------ */
    /* إنشاء السعة */
    /* ------------------------------------------------------------------ */

    public function test_a_capacity_is_created_once_per_branch_year_and_grade(): void
    {
        $branch = $this->branch();
        $year = $this->year();
        $grade = 'صف-فريد-'.random_int(1000, 9999);

        $payload = [
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'grade' => $grade,
            'approved' => 25,
        ];

        $this->postJson('/api/v1/seats/capacities', $payload, $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.grade', $grade)
            ->assertJsonPath('data.approved', 25)
            ->assertJsonPath('data.available', 25);

        // التكرار تعارض صريح 409 لا صمت: التحديث التلقائي يوهم
        // العميل بأنه أنشأ سعة بينما هو عدّل قائمة.
        $this->postJson('/api/v1/seats/capacities', $payload, $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::DUPLICATE);

        $this->assertSame(1, Capacity::where('grade', $grade)->count());

        $this->assertDatabaseHas('audit_logs', ['action' => 'capacity.created', 'module' => 'M05']);
    }

    public function test_a_branch_outside_the_callers_scope_is_rejected(): void
    {
        $rival = $this->rivalTenant(['M05']);

        $this->postJson('/api/v1/seats/capacities', [
            'branch_id' => $rival['branch']->id,
            'academic_year_id' => $this->year()->id,
            'grade' => 'صف-خارج-النطاق',
            'approved' => 10,
        ], $this->admin())
            ->assertStatus(422);
    }

    public function test_lowering_capacity_below_committed_is_a_conflict_unless_documented(): void
    {
        $branch = $this->branch();
        $year = $this->year();
        $grade = 'صف-خفض-'.random_int(1000, 9999);

        $capacity = $this->makeCapacity($branch->id, $year->id, $grade, approved: 5);
        $this->makeApplication($grade, $branch->id, $year->id, 'enrolled', 'accept', null);

        // السعة المسجَّلة 1، فالسعة الجديدة يجب أن تنزل تحتها (0)
        // وإلا لم يكن هناك تعارض أصلاً.
        $this->patchJson("/api/v1/seats/capacities/{$capacity->id}", ['approved' => 0], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::CAPACITY_BELOW_COMMITTED);

        // للاستثناء الموثّق: يسمح التغيير ويُدوَّن.
        $this->patchJson("/api/v1/seats/capacities/{$capacity->id}", [
            'approved' => 0,
            'exception_note' => 'قرار إدارة: تجاوز مقصود',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.approved', 0)
            ->assertJsonPath('data.is_overcommitted', true)
            ->assertJsonPath('data.exception_note', 'قرار إدارة: تجاوز مقصود');

        $this->assertDatabaseHas('audit_logs', ['action' => 'capacity.changed_exception']);
    }

    /* ------------------------------------------------------------------ */
    /* الرسوم */
    /* ------------------------------------------------------------------ */

    public function test_fees_are_listed_on_their_own_tab_with_kind_reference(): void
    {
        $this->getJson('/api/v1/seats?tab=fees', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.tab', 'fees')
            ->assertJsonStructure([
                'data' => [['id', 'name', 'kind', 'kind_label', 'amount', 'grade', 'is_active', 'branch', 'academic_year']],
            ]);

        $this->getJson('/api/v1/seats/filters', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.fee_kinds.0.key', 'admission')
            ->assertJsonStructure([
                'data' => ['reference', 'tabs' => [['key', 'label']], 'fee_kinds' => [['key', 'label']], 'grades'],
            ]);
    }

    public function test_a_fee_is_created_with_its_kind_and_amount(): void
    {
        $branch = $this->branch();
        $year = $this->year();

        $this->postJson('/api/v1/seats/fees', [
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'name' => 'رسم اختبار',
            'kind' => 'installment',
            'amount' => 15000,
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.kind', 'installment')
            ->assertJsonPath('data.amount', 15000);
    }

    public function test_an_unknown_fee_kind_is_rejected(): void
    {
        $this->postJson('/api/v1/seats/fees', [
            'branch_id' => $this->branch()->id,
            'academic_year_id' => $this->year()->id,
            'name' => 'رسم غير معروف',
            'kind' => 'bribe',
            'amount' => 10,
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'kind');
    }

    /* ------------------------------------------------------------------ */
    /* التسجيل */
    /* ------------------------------------------------------------------ */

    public function test_registration_requires_an_accept_decision_first(): void
    {
        // القبول شرط التسجيل: طلب دون قرار «قبول» يُرفض ولو كان
        // للمقعد متاح.
        $application = Application::create([
            'organization_id' => $this->primaryOrg()->id,
            'opportunity_id' => $this->freshOpportunity()->id,
            'academic_year_id' => $this->year()->id,
            'branch_id' => $this->branch()->id,
            'status' => 'decision',
            'first_name' => 'بلا',
            'phone' => '0500000001',
        ]);

        $this->postJson("/api/v1/seats/applications/{$application->id}/register", [], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::REGISTRATION_REQUIRES_ACCEPT);

        $this->assertNull($application->fresh()->registration_number);
    }

    public function test_registration_is_refused_when_the_seat_is_exhausted(): void
    {
        $branch = $this->branch();
        $year = $this->year();
        $grade = 'صف-نفد-'.random_int(1000, 9999);

        // سعة صفر: أي تسجيل مرفوض حتى لو كان القرار «قبول».
        $this->makeCapacity($branch->id, $year->id, $grade, approved: 0);

        $application = $this->makeApplication($grade, $branch->id, $year->id, 'decision', 'accept', now()->addDays(5));

        $this->postJson("/api/v1/seats/applications/{$application->id}/register", [], $this->admin())
            ->assertStatus(409);

        $this->assertNull($application->fresh()->registration_number);
    }

    public function test_registration_enrolls_and_stamps_a_number(): void
    {
        $branch = $this->branch();
        $year = $this->year();
        $grade = 'صف-تسجيل-ناجح-'.random_int(1000, 9999);

        $this->makeCapacity($branch->id, $year->id, $grade, approved: 10);

        $application = $this->makeApplication($grade, $branch->id, $year->id, 'decision', 'accept', now()->addDays(5));

        $this->postJson("/api/v1/seats/applications/{$application->id}/register", [], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'enrolled')
            ->assertJsonPath('data.enrollment.is_enrolled', true);

        $fresh = $application->fresh();

        $this->assertNotNull($fresh->registration_number);
        $this->assertNotNull($fresh->registered_at);
        $this->assertNull($fresh->seat_hold_until, 'التسجيل يُخرج المقعد من الحجوزات.');
    }

    public function test_a_caller_supplied_registration_number_is_kept(): void
    {
        $branch = $this->branch();
        $year = $this->year();
        $grade = 'صف-رقم-مخصص-'.random_int(1000, 9999);

        $this->makeCapacity($branch->id, $year->id, $grade, approved: 10);

        $application = $this->makeApplication($grade, $branch->id, $year->id, 'decision', 'accept', now()->addDays(5));

        $this->postJson("/api/v1/seats/applications/{$application->id}/register", [
            'registration_number' => 'SF-CUSTOM-0001',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.enrollment.registration_number', 'SF-CUSTOM-0001');
    }

    /* ------------------------------------------------------------------ */
    /* العزل */
    /* ------------------------------------------------------------------ */

    public function test_a_rival_capacity_and_fee_are_invisible_and_not_editable(): void
    {
        $rival = $this->rivalTenant(['M05']);

        $theirCapacity = Capacity::create([
            'organization_id' => $rival['org']->id,
            'branch_id' => $rival['branch']->id,
            'academic_year_id' => $rival['year']->id,
            'grade' => 'Rival Grade',
            'approved' => 10,
        ]);

        $theirFee = Fee::create([
            'organization_id' => $rival['org']->id,
            'branch_id' => $rival['branch']->id,
            'academic_year_id' => $rival['year']->id,
            'name' => 'Rival Fee',
            'kind' => 'admission',
            'amount' => 100,
            'active' => true,
        ]);

        $this->getJson('/api/v1/seats', $this->admin())
            ->assertOk()
            ->assertJsonMissing(['grade' => 'Rival Grade']);

        $this->getJson('/api/v1/seats?tab=fees', $this->admin())
            ->assertOk()
            ->assertJsonMissing(['name' => 'Rival Fee']);

        $this->patchJson("/api/v1/seats/capacities/{$theirCapacity->id}", [
            'approved' => 99,
        ], $this->admin())->assertNotFound();

        $this->assertSame(10, $theirCapacity->fresh()->approved);
    }

    public function test_a_rival_application_cannot_be_registered(): void
    {
        $rival = $this->rivalTenant(['M05']);

        $theirApplication = Application::create([
            'organization_id' => $rival['org']->id,
            'opportunity_id' => $rival['opportunity']->id,
            'academic_year_id' => $rival['year']->id,
            'branch_id' => $rival['branch']->id,
            'status' => 'decision',
            'decision_type' => 'accept',
            'first_name' => 'Rival',
            'phone' => '0509999999',
            'seat_hold_until' => now()->addDays(5),
        ]);

        $this->postJson("/api/v1/seats/applications/{$theirApplication->id}/register", [], $this->admin())
            ->assertNotFound();

        $this->assertNull($theirApplication->fresh()->registration_number);
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحيات */
    /* ------------------------------------------------------------------ */

    public function test_reading_requires_the_screen_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M01', 'key' => 'm01.screen'],
        ], $this->primaryOrg());

        $this->getJson('/api/v1/seats', $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm05.screen');
    }

    public function test_writing_requires_the_record_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M05', 'key' => 'm05.screen'],
        ], $this->primaryOrg());

        $headers = $this->tokenFor($user);

        $this->getJson('/api/v1/seats', $headers)->assertOk();

        $this->postJson('/api/v1/seats/capacities', [
            'branch_id' => $this->branch()->id,
            'academic_year_id' => $this->year()->id,
            'grade' => 'صف-مرفوض-'.random_int(1000, 9999),
            'approved' => 10,
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm05.record');

        $this->postJson('/api/v1/seats/fees', [
            'branch_id' => $this->branch()->id,
            'academic_year_id' => $this->year()->id,
            'name' => 'رسم مرفوض',
            'kind' => 'admission',
            'amount' => 10,
        ], $headers)->assertForbidden();

        $this->assertDatabaseMissing('fees', ['name' => 'رسم مرفوض']);
    }

    /* ------------------------------------------------------------------ */
    /* مساعدات */
    /* ------------------------------------------------------------------ */

    /* ------------------------------------------------------------------ */
    /* S06 seat_hold_auto_release */
    /* ------------------------------------------------------------------ */

    public function test_overdue_holds_are_released_when_the_organization_allows_auto_release(): void
    {
        $application = $this->makeApplication(
            grade: 'صف-تحرير-'.random_int(1000, 9999),
            branchId: $this->branch()->id,
            yearId: $this->year()->id,
            status: 'decision',
            decisionType: 'accept',
            holdUntil: now()->subDay(),
        );

        $expired = app(SeatService::class)->expireOverdueHolds();

        $this->assertSame(1, $expired);
        $this->assertNotNull($application->fresh()->hold_expired_at);
    }

    public function test_overdue_holds_survive_when_the_organization_turned_auto_release_off(): void
    {
        // _setting معطّل: الأمر `seats:expire` يعمل لكل المؤسسات بلا
        // تمييز، فمؤسسة عطّلت Liberation التلقائي كانت تفقد مقاعدها
        // المدفوعة عند 03:15 رغم أن مربّعها says لا. الفحص في الخدمة
        // نفسها لا في الأمر.
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'seat_hold_auto_release'],
            ['group' => 's06', 'value' => false, 'is_default' => false],
        );

        $application = $this->makeApplication(
            grade: 'صف-محفوظ-'.random_int(1000, 9999),
            branchId: $this->branch()->id,
            yearId: $this->year()->id,
            status: 'decision',
            decisionType: 'accept',
            holdUntil: now()->subDay(),
        );

        $expired = app(SeatService::class)->expireOverdueHolds();

        $this->assertSame(0, $expired, 'الأمر يحرر حجزاً لمؤسسة عطّلت Liberation التلقائي.');
        $this->assertNull(
            $application->fresh()->hold_expired_at,
            'hold_expired_at دُوّن رغم تعطيل Liberation التلقائي.',
        );
    }

    public function test_the_toggle_is_scoped_to_its_own_organization_only(): void
    {
        // مؤسسة معطّلة لا تعطّل غيرها: الأمر ليس إعداداً عاماً.
        OrganizationSetting::updateOrCreate(
            ['organization_id' => $this->primaryOrg()->id, 'key' => 'seat_hold_auto_release'],
            ['group' => 's06', 'value' => false, 'is_default' => false],
        );

        $rival = $this->rivalTenant(['M05']);

        $theirApplication = Application::create([
            'organization_id' => $rival['org']->id,
            'opportunity_id' => $rival['opportunity']->id,
            'academic_year_id' => $rival['year']->id,
            'branch_id' => $rival['branch']->id,
            'status' => 'decision',
            'decision_type' => 'accept',
            'first_name' => 'Rival',
            'phone' => '0508888888',
            'seat_hold_until' => now()->subDay(),
        ]);

        app(SeatService::class)->expireOverdueHolds();

        $this->assertNotNull(
            $theirApplication->fresh()->hold_expired_at,
            'إعداد مؤسسة أخرى حرّر حجزها.',
        );
    }

    private function makeCapacity(int $branchId, int $yearId, string $grade, int $approved): Capacity
    {
        return Capacity::create([
            'organization_id' => $this->primaryOrg()->id,
            'branch_id' => $branchId,
            'academic_year_id' => $yearId,
            'grade' => $grade,
            'approved' => $approved,
            'status' => 'active',
        ]);
    }

    private function makeApplication(
        string $grade,
        int $branchId,
        int $yearId,
        string $status,
        ?string $decisionType,
        mixed $holdUntil,
    ): Application {
        return Application::create([
            'organization_id' => $this->primaryOrg()->id,
            'opportunity_id' => $this->freshOpportunity()->id,
            'academic_year_id' => $yearId,
            'branch_id' => $branchId,
            'grade' => $grade,
            'status' => $status,
            'decision_type' => $decisionType,
            'decided_at' => $decisionType ? now() : null,
            'seat_hold_until' => $holdUntil,
            'first_name' => 'طالب',
            'phone' => '05'.random_int(10000000, 99999999),
        ]);
    }

    private function capacityRow(int $capacityId): array
    {
        $rows = collect($this->getJson('/api/v1/seats?per_page=100', $this->admin())
            ->assertOk()->json('data'));

        $row = $rows->firstWhere('id', $capacityId);

        $this->assertNotNull($row, "السعة {$capacityId} غير ظاهرة في القائمة.");

        return $row;
    }
}
