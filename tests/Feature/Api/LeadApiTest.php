<?php

namespace Tests\Feature\Api;

use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M01/M02 عبر الـ API: الترقيم، الفلاتر، والعدّادات.
 *
 * والأهم: العزل. اختبار ناجح لا يثبت أن مديراً لا يرى فرصة
 * مؤسسة أخرى — يثبت فقط أن المسار يقرأ.
 */
class LeadApiTest extends ApiTestCase
{
    /** @return array<string, string> */
    private function headers(): array
    {
        $admin = User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertCreated()->json('data.access_token');

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_leads_list_is_paginated_with_a_counters_block(): void
    {
        $response = $this->getJson('/api/v1/leads', $this->headers());

        $response->assertOk()->assertJsonStructure([
            'data' => [[
                'id', 'status', 'status_label', 'status_order', 'is_terminal',
                'first_name', 'full_name', 'grade', 'branch', 'inquiries_count',
            ]],
            'meta' => [
                'tab',
                'counts' => ['all', 'active', 'week', 'followups', 'enrolled', 'inquiries', 'by_stage'],
                'pagination' => ['current_page', 'per_page', 'total', 'last_page', 'from', 'to', 'has_more'],
            ],
        ]);
    }

    public function test_per_page_is_honoured_and_bounded(): void
    {
        $this->getJson('/api/v1/leads?per_page=1', $this->headers())
            ->assertOk()
            ->assertJsonPath('meta.pagination.per_page', 1)
            ->assertJsonCount(1, 'data');

        // خارج المدى: خطأ صريح لا صمت (هنا مقصود، بخلاف الفلاتر).
        $this->getJson('/api/v1/leads?per_page=5000', $this->headers())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'out_of_range');
    }

    public function test_counters_are_not_narrowed_by_an_active_search_filter(): void
    {
        $headers = $this->headers();

        $all = $this->getJson('/api/v1/leads', $headers);
        $filtered = $this->getJson('/api/v1/leads?search=zzzz-no-such-lead', $headers);

        // البحث لا يعيد نتائج.
        $filtered->assertOk()->assertJsonCount(0, 'data');

        // لكن العدّادات تبقى على النطاق الكامل: لو هبطت لأمكن أن
        // يظن العميل أن كل بياناته محذوفة.
        $this->assertSame(
            $all->json('meta.counts.all'),
            $filtered->json('meta.counts.all'),
        );
    }

    public function test_an_invalid_tab_is_rejected_rather_than_ignored(): void
    {
        $this->getJson('/api/v1/leads?tab=nonsense', $this->headers())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'tab');
    }

    public function test_lead_detail_bundles_all_six_tabs_in_one_call(): void
    {
        $lead = Opportunity::firstOrFail();

        $this->getJson('/api/v1/leads/'.$lead->id, $this->headers())
            ->assertOk()
            ->assertJsonPath('data.id', $lead->id)
            ->assertJsonStructure([
                'data' => [
                    'id', 'full_name', 'status',
                    'inquiries', 'applications', 'visits', 'activity', 'allowed_transitions',
                ],
            ]);
    }

    public function test_missing_lead_returns_404_in_the_json_envelope(): void
    {
        $this->getJson('/api/v1/leads/999999', $this->headers())
            ->assertNotFound()
            ->assertJsonPath('data', null)
            ->assertJsonPath('errors.0.code', 'not_found');
    }

    // عزل المستأجر يغطيه TenantIsolationTest: يبني مؤسسة ثانية حقيقية،
    // فلا يبقى هنا اختبار معلّق على «ربما لم تُزرع مؤسسة أخرى».

    public function test_stages_tab_returns_columns_with_counts_and_a_preview(): void
    {
        $response = $this->getJson('/api/v1/leads?tab=stages', $this->headers());

        $response->assertOk()
            ->assertJsonStructure([
                'data' => ['columns' => [[
                    'stage', 'label', 'color', 'count', 'items',
                ]]],
                'meta' => ['tab', 'counts'],
            ])
            ->assertJsonPath('data.columns.0.stage', 'new');
    }

    public function test_dashboard_returns_kpis_and_todays_lists(): void
    {
        $this->getJson('/api/v1/dashboard', $this->headers())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'kpis' => [
                        'leads' => ['total', 'by_stage'],
                        'visits' => ['total', 'today', 'by_status'],
                        'applications' => ['total', 'by_status'],
                        'enrolled',
                        'needs_action' => [
                            'leads_without_next_follow_up',
                            'overdue_visits',
                            'applications_waiting_documents',
                            'holds_expiring',
                        ],
                    ],
                    'today_visits', 'upcoming_visits', 'recent_applications', 'recent_leads',
                ],
            ]);
    }

    public function test_dashboard_kpis_match_the_real_row_count(): void
    {
        $headers = $this->headers();

        $apiCount = $this->getJson('/api/v1/dashboard/kpis', $headers)
            ->assertOk()
            ->json('data.leads.total');

        $dbCount = Opportunity::count();

        $this->assertSame($dbCount, $apiCount);
    }

    public function test_validation_errors_are_machine_readable(): void
    {
        $this->postJson('/api/v1/leads', ['grade' => 'x'], $this->headers())
            ->assertStatus(422)
            ->assertJsonPath('data', null)
            ->assertJsonStructure([
                'errors' => [['code', 'field', 'messages']],
            ]);
    }

    /* ------------------------------------------------------------------ */
    /* الصلاحيات */
    /* ------------------------------------------------------------------ */

    public function test_reading_requires_the_screen_permission(): void
    {
        $user = $this->userWithPermissions([
            ['module' => 'M01', 'key' => 'm01.screen'],
        ], $this->primaryOrg());

        $this->getJson('/api/v1/leads', $this->tokenFor($user))
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm02.screen');
    }

    /**
     * استفسار على فرصة جديدة، بتاريخ `sent_at` محدَّد.
     *
     * `sent_at` لا يُضبط في `storeInquiry` إلا بقيمة الآن، فيحتاج اختبار
     * الفلاتر الزمنية إلى صفّ يُبنى مباشرة.
     */
    private function inquiry(string $channel, string $content, ?Carbon $sentAt = null): Inquiry
    {
        $org = $this->primaryOrg();

        $record = Inquiry::create([
            'organization_id' => $org->id,
            'opportunity_id' => $this->freshOpportunity($org)->id,
            'channel' => $channel,
            'direction' => 'out',
            'content' => $content,
            'sent_by' => User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail()->id,
        ]);

        if ($sentAt !== null) {
            $record->forceFill(['sent_at' => $sentAt])->save();
        }

        return $record->fresh();
    }

    public function test_inquiries_tab_names_the_lead_it_belongs_to(): void
    {
        // The tab is cross-lead, so a row is meaningless without the lead's
        // name. `inquiriesTab` eager-loads `opportunity.branch` and the resource
        // serializes it; without that the client can only show a raw id.
        $lead = $this->freshOpportunity($this->primaryOrg());
        $org = $this->primaryOrg();

        Inquiry::create([
            'organization_id' => $org->id,
            'opportunity_id' => $lead->id,
            'channel' => 'whatsapp',
            'direction' => 'in',
            'content' => 'نود معرفة الرسوم',
            'sent_by' => User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail()->id,
        ]);

        $this->getJson('/api/v1/leads?tab=inquiries&per_page=100', $this->headers())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['opportunity' => ['id', 'full_name', 'branch']]],
            ]);

        // The seed already carries inquiries, so the new row is located by its
        // own content rather than assumed to be first. `per_page=100` is load-
        // bearing: this tab is paginated across leads, so without it the row
        // silently falls off page one once the seed grows past the page size.
        $rows = collect($this->getJson('/api/v1/leads?tab=inquiries&per_page=100', $this->headers())->json('data'))
            ->keyBy(fn (array $row) => $row['content']);

        $this->assertSame(
            $lead->full_name,
            $rows['نود معرفة الرسوم']['opportunity']['full_name'] ?? null,
        );
        $this->assertSame(
            $lead->id,
            $rows['نود معرفة الرسوم']['opportunity']['id'] ?? null,
        );
    }

    public function test_a_saved_inquiry_answers_without_the_lead_nested(): void
    {
        // `storeInquiry` loads only the sender, because the caller posted to a
        // lead it already had. The client therefore has to treat `opportunity`
        // as absent here rather than inventing a blank lead from the id.
        $lead = $this->freshOpportunity($this->primaryOrg());

        $this->postJson("/api/v1/leads/{$lead->id}/inquiries", [
            'channel' => 'whatsapp',
            'direction' => 'out',
            'content' => 'تمت الإجابة عن الرسوم',
        ], $this->headers())
            ->assertCreated()
            ->assertJsonPath('data.content', 'تمت الإجابة عن الرسوم');

        $this->assertDatabaseHas('inquiries', [
            'opportunity_id' => $lead->id,
            'content' => 'تمت الإجابة عن الرسوم',
        ]);
    }

    public function test_the_inquiry_endpoint_rejects_a_channel_it_never_offered(): void
    {
        // The composer builds its options from `/leads/filters`. This pins that
        // the endpoint really does refuse anything else, which is why the client
        // must never offer a hardcoded channel list.
        $lead = $this->freshOpportunity($this->primaryOrg());

        $this->postJson("/api/v1/leads/{$lead->id}/inquiries", [
            'channel' => 'carrier_pigeon',
            'direction' => 'out',
            'content' => 'تجربة',
        ], $this->headers())
            ->assertUnprocessable()
            // Not Laravel's default validation shape: the controller answers an
            // unusable reference with the same `invalid_reference` envelope the
            // filters use, which is what the client keys its retry off.
            ->assertJsonPath('errors.0.code', 'invalid_reference')
            ->assertJsonPath('errors.0.field', 'channel');

        $this->assertDatabaseMissing('inquiries', ['opportunity_id' => $lead->id]);
    }

    public function test_the_inquiry_channel_filter_narrows_to_that_channel(): void
    {
        $headers = $this->headers();

        $kept = $this->inquiry('whatsapp', 'قناة واتساب');
        $dropped = $this->inquiry('phone', 'قناة هاتف');

        // The seed already carries inquiries, so membership is checked over the
        // whole page rather than assuming index 0 is the row just created.
        $ids = array_column(
            $this->getJson('/api/v1/leads?tab=inquiries&channel=whatsapp&per_page=100', $headers)
                ->assertOk()->json('data'),
            'id',
        );

        $this->assertContains($kept->id, $ids);
        $this->assertNotContains($dropped->id, $ids);
    }

    public function test_an_inquiry_channel_outside_the_reference_is_rejected(): void
    {
        // Not silently dropped: a list that looks filtered but is not is the
        // exact failure mode this endpoint used to have for `status`.
        $this->getJson('/api/v1/leads?tab=inquiries&channel=carrier_pigeon', $this->headers())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'invalid_reference')
            ->assertJsonPath('errors.0.field', 'channel');
    }

    public function test_an_unknown_inquiry_status_is_rejected_not_ignored(): void
    {
        $this->getJson('/api/v1/leads?tab=inquiries&status=not_a_status', $this->headers())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'invalid_reference')
            ->assertJsonPath('errors.0.field', 'status');
    }

    public function test_the_inquiry_date_filter_includes_both_end_days(): void
    {
        $headers = $this->headers();

        // The classic `to <= midnight` bug drops everything sent on the last
        // day, so the boundary row is the one that matters: the middle inquiry
        // sits exactly on `date_to` and must survive.
        $before = $this->inquiry('chat', 'قبل', now()->subDays(5));
        $onTheEdge = $this->inquiry('chat', 'على الحد', now()->subDays(2));
        $after = $this->inquiry('chat', 'بعد', now());

        $from = now()->subDays(3)->toDateString();
        $to = now()->subDays(2)->toDateString();

        $ids = collect(
            $this->getJson("/api/v1/leads?tab=inquiries&date_from={$from}&date_to={$to}&per_page=100", $headers)
                ->assertOk()
                ->json('data')
        )->pluck('id')->all();

        $this->assertContains($onTheEdge->id, $ids, 'the closing day must not be dropped');
        $this->assertNotContains($before->id, $ids);
        $this->assertNotContains($after->id, $ids);
    }

    public function test_a_malformed_inquiry_date_is_rejected(): void
    {
        $this->getJson('/api/v1/leads?tab=inquiries&date_from=2026-13-45', $this->headers())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'date_from');
    }

    public function test_an_inverted_inquiry_date_range_is_rejected_not_silently_empty(): void
    {
        // An empty page would read as "no inquiries", not "that range makes no
        // sense" - the same silent-filter trap C12 was opened for.
        $this->inquiry('chat', 'داخل النطاق', now()->subDays(5));

        $this->getJson(
            '/api/v1/leads?tab=inquiries&date_from=2026-03-20&date_to=2026-03-01',
            $this->headers()
        )
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'out_of_range')
            ->assertJsonPath('errors.0.field', 'date_to');
    }

    public function test_the_inquiries_tab_honours_sort_direction(): void
    {
        $headers = $this->headers();

        $older = $this->inquiry('chat', 'الأقدم', now()->subDays(3));
        $newer = $this->inquiry('chat', 'الأحدث', now()->subDay());

        $desc = array_column(
            $this->getJson('/api/v1/leads?tab=inquiries&sort=sent_at&sort_dir=desc&per_page=100', $headers)
                ->assertOk()->json('data'),
            'id',
        );
        $asc = array_column(
            $this->getJson('/api/v1/leads?tab=inquiries&sort=sent_at&sort_dir=asc&per_page=100', $headers)
                ->assertOk()->json('data'),
            'id',
        );

        $descNewer = array_search($newer->id, $desc, true);
        $descOlder = array_search($older->id, $desc, true);
        $ascNewer = array_search($newer->id, $asc, true);
        $ascOlder = array_search($older->id, $asc, true);

        $this->assertLessThan($descOlder, $descNewer, 'newest should lead a descending list');
        $this->assertLessThan($ascNewer, $ascOlder, 'oldest should lead an ascending list');
    }

    public function test_sorting_the_inquiries_tab_by_a_lead_column_is_rejected(): void
    {
        // `last_activity_at` lives on opportunities, not inquiries. Accepting it
        // would be a 500; ignoring it would be a list that does not match the
        // control the user just touched.
        $this->getJson('/api/v1/leads?tab=inquiries&sort=last_activity_at', $this->headers())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'invalid_sort')
            ->assertJsonPath('errors.0.field', 'sort');
    }

    public function test_sorting_a_lead_tab_by_sent_at_is_rejected(): void
    {
        // The mirror of the case above, and the one the client's sort menu can
        // actually cause: `sent_at` exists on inquiries alone, so a lead tab
        // offering it turns a tap into a 422 naming a column the menu invented.
        // Pinned so the client's `LeadSort.leadTabSorts` exclusion has a server
        // side to agree with.
        $this->getJson('/api/v1/leads?sort=sent_at', $this->headers())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'invalid_sort')
            ->assertJsonPath('errors.0.field', 'sort');
    }

    public function test_the_lead_tabs_accept_exactly_the_five_columns_the_client_offers(): void
    {
        // The client offers `last_activity_at`, `created_at`,
        // `next_follow_up_at`, `status` and `first_name` on the lead tabs. Each
        // must actually sort, or the menu is offering a 422.
        foreach ([
            'last_activity_at',
            'created_at',
            'next_follow_up_at',
            'status',
            'first_name',
        ] as $sort) {
            $this->getJson("/api/v1/leads?sort={$sort}&sort_dir=asc&per_page=100", $this->headers())
                ->assertOk()
                ->assertJsonStructure(['data']);
        }
    }

    public function test_writing_requires_the_record_permission(): void
    {
        // m02.screen وحده كان يكفي للإنشاء وتغيير الحالة وتسجيل
        // الاستفسار: لا فحص مستوى «سجل» في أي مسار كتابة بـ M02.
        $user = $this->userWithPermissions([
            ['module' => 'M02', 'key' => 'm02.screen'],
        ], $this->primaryOrg());

        $headers = $this->tokenFor($user);

        $this->getJson('/api/v1/leads', $headers)->assertOk();

        $branch = $this->branch();
        $year = $this->year();

        $this->postJson('/api/v1/leads', [
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'grade' => 'الأول الابتدائي',
            'first_name' => 'مرفوض',
            'phone' => '0501110001',
            'source' => 'phone',
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm02.record');

        $this->assertDatabaseMissing('opportunities', ['phone' => '0501110001']);

        // على فرصة قائمة: التعديل والحالة والاستفسار محجوبة كلها.
        $lead = $this->freshOpportunity($this->primaryOrg());

        $this->patchJson("/api/v1/leads/{$lead->id}", [
            'first_name' => 'مchanged',
            'phone' => $lead->phone,
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('meta.required_permission', 'm02.record');

        $this->postJson("/api/v1/leads/{$lead->id}/status", [
            'status' => 'contacted',
        ], $headers)
            ->assertForbidden();

        $this->postJson("/api/v1/leads/{$lead->id}/inquiries", [
            'channel' => 'phone',
            'direction' => 'out',
            'content' => 'مرحباً',
        ], $headers)
            ->assertForbidden();

        $fresh = $lead->fresh();

        $this->assertSame($lead->first_name, $fresh->first_name);
        $this->assertSame($lead->status, $fresh->status);
        $this->assertDatabaseMissing('inquiries', ['opportunity_id' => $lead->id]);
    }

    /* ------------------------------------------------------------------ */
    /* R19: الإنشاء والتعديل — كانا مغطّيين بالحجب فقط، لا بمسار النجاح */

    /**
     * A valid create payload. Every test that needs a lead on disk should reach
     * it through here, so a change to the create contract breaks one place.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function createPayload(array $overrides = []): array
    {
        return array_merge([
            'branch_id' => $this->branch()->id,
            'academic_year_id' => $this->year()->id,
            'grade' => 'الأول الابتدائي',
            'first_name' => 'جديد',
            'last_name' => 'كامل',
            'phone' => '0501234567',
            'source' => 'whatsapp',
        ], $overrides);
    }

    public function test_creating_a_lead_persists_it_with_the_defaults_the_client_cannot_see(): void
    {
        $admin = User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();

        $response = $this->postJson('/api/v1/leads', $this->createPayload([
            'email' => 'new@example.test',
            'guardian_name' => 'وليّ الأمر',
            'guardian_relation' => 'أب',
            'notes' => 'سجل يدوي',
        ]), $this->headers())
            ->assertCreated()
            // The response must come back shaped like the list, or the client
            // needs a second parser for a row it already knows how to read.
            ->assertJsonStructure(['data' => [
                'id', 'first_name', 'full_name', 'status', 'status_label',
                'grade', 'branch', 'academic_year',
            ]]);

        $created = Opportunity::where('phone', '0501234567')->firstOrFail();

        $this->assertSame('new', $created->status, 'a filed lead starts at the first stage');
        $this->assertSame($this->primaryOrg()->id, $created->organization_id);
        $this->assertSame($admin->id, $created->created_by);
        $this->assertSame(
            $admin->id,
            $created->assigned_to,
            'an unassigned lead belongs to whoever filed it, not to nobody',
        );
        $this->assertNotNull(
            $created->last_activity_at,
            'without it the new lead does not sort as recent activity on the list',
        );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'opportunity.created',
            'entity_type' => $created->getMorphClass(),
            'entity_id' => (string) $created->id,
            'module' => 'M02',
        ]);

        // Omitted optional fields are null, not the strings "" that a web form
        // posts for an untouched input.
        $this->assertSame('new@example.test', $created->email);
        $this->assertSame('وليّ الأمر', $created->guardian_name);
    }

    public function test_creating_a_lead_names_every_field_it_found_missing(): void
    {
        // A form needs the field names, not a single opaque "invalid payload",
        // or the user is left guessing which box to fill.
        $response = $this->postJson('/api/v1/leads', [], $this->headers())
            ->assertUnprocessable();

        $fields = array_column($response->json('errors'), 'field');

        foreach (['branch_id', 'first_name', 'phone', 'source'] as $required) {
            $this->assertContains($required, $fields);
        }

        // C-2 (Phase 2): الفرصة قد تكون ناقصة — العام والصف لم يعودا مطلوبين عند الإنشاء
        // (PDF «السجل يُسمح بأن يكون ناقصًا»)؛ يشترطهما الوسم «جاهز» وأول حفظ للطلب.
        $this->assertNotContains('academic_year_id', $fields);
        $this->assertNotContains('grade', $fields);
    }

    public function test_creating_a_lead_rejects_a_source_outside_the_reference(): void
    {
        // `source` is a pick-list, not free text: accepting an unknown value
        // stores a row nothing can ever filter by.
        $this->postJson('/api/v1/leads', $this->createPayload(['source' => 'carrier_pigeon']), $this->headers())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.field', 'source');

        $this->assertDatabaseMissing('opportunities', ['phone' => '0501234567']);
    }

    public function test_creating_a_lead_rejects_an_academic_year_from_another_tenant(): void
    {
        // `branch_id` is covered by TenantIsolationTest; the year is a separate
        // check (`assertAcademicYear`) and was reachable with any integer.
        $rival = $this->rivalTenant();

        $this->postJson(
            '/api/v1/leads',
            $this->createPayload(['academic_year_id' => $rival['year']->id]),
            $this->headers()
        )
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'invalid_reference')
            ->assertJsonPath('errors.0.field', 'academic_year_id');

        $this->assertDatabaseMissing('opportunities', ['phone' => '0501234567']);
    }

    public function test_updating_a_lead_leaves_the_fields_it_did_not_send_alone(): void
    {
        // PATCH is `sometimes` per field, so a form that edits the phone number
        // must not blank out the guardian details it never rendered.
        $lead = $this->freshOpportunity($this->primaryOrg(), [
            'phone' => '0507770001',
            'last_name' => 'الأصلي',
        ]);
        $lead->forceFill([
            'email' => 'keep@example.test',
            'guardian_name' => 'وليّ محفوظ',
            'notes' => 'ملاحظة محفوظة',
        ])->save();

        $this->patchJson("/api/v1/leads/{$lead->id}", [
            'first_name' => 'معدّل',
        ], $this->headers())
            ->assertOk()
            ->assertJsonPath('data.first_name', 'معدّل');

        $fresh = $lead->fresh();

        $this->assertSame('الأصلي', $fresh->last_name);
        $this->assertSame('keep@example.test', $fresh->email);
        $this->assertSame('وليّ محفوظ', $fresh->guardian_name);
        $this->assertSame('ملاحظة محفوظة', $fresh->notes);
        $this->assertSame('0507770001', $fresh->phone);
    }

    public function test_updating_a_lead_can_explicitly_unassign_it(): void
    {
        // null means "nobody". An empty string from an untouched web form is
        // not a meaning, and the endpoint converts it before it reaches a
        // numeric column.
        $lead = $this->freshOpportunity($this->primaryOrg());
        $lead->forceFill(['assigned_to' => $this->primaryAdmin()->id])->save();

        $this->patchJson("/api/v1/leads/{$lead->id}", [
            'assigned_to' => '',
        ], $this->headers())->assertOk();

        $this->assertNull($lead->fresh()->assigned_to);
    }

    public function test_updating_a_lead_rejects_an_assignee_from_another_tenant(): void
    {
        // Assigning a rival's user id would leak their name into our pipeline
        // and hand our work to somebody who cannot see it.
        $rival = $this->rivalTenant();
        $lead = $this->freshOpportunity($this->primaryOrg());

        $this->patchJson("/api/v1/leads/{$lead->id}", [
            'assigned_to' => $rival['user']->id,
        ], $this->headers())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.field', 'assigned_to');

        $this->assertNotSame($rival['user']->id, $lead->fresh()->assigned_to);
    }

    public function test_updating_a_lead_records_what_actually_changed(): void
    {
        // The audit trail exists so a change cannot be made quietly. A field
        // that is updatable but missing from the diff is written to the record
        // and leaves no trace of *what* was written.
        $lead = $this->freshOpportunity($this->primaryOrg());

        $this->patchJson("/api/v1/leads/{$lead->id}", [
            'next_follow_up_at' => now()->addWeek()->toDateTimeString(),
            'birth_date' => '2018-03-14',
        ], $this->headers())->assertOk();

        $log = DB::table('audit_logs')
            ->where('entity_type', $lead->getMorphClass())
            ->where('entity_id', (string) $lead->id)
            ->where('action', 'opportunity.updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($log, 'an edit has to leave an audit entry');

        $new = json_decode((string) $log->new_values, true);

        $this->assertArrayHasKey(
            'next_follow_up_at',
            $new,
            'scheduling the next follow-up drives the follow-ups tab, so it is exactly the change worth recording',
        );
        $this->assertArrayHasKey(
            'birth_date',
            $new,
            'a corrected date of birth is a record change, not a neutral keystroke',
        );
    }

    public function test_every_field_the_update_contract_accepts_reaches_the_audit(): void
    {
        // The guard against the field list and the contract drifting apart.
        // `birth_date` and `next_follow_up_at` were updatable but unaudited,
        // and no single-field test noticed - so this walks the whole contract
        // and demands each field show up in the diff it caused.
        $headers = $this->headers();

        $values = [
            'first_name' => 'اسم',
            'last_name' => 'لقب',
            'english_name' => 'Name',
            'birth_date' => '2018-03-14',
            'phone' => '0508880001',
            'email' => 'audit@example.test',
            'guardian_name' => 'وليّ',
            'guardian_relation' => 'أم',
            'notes' => 'ملاحظة',
            'assigned_to' => $this->primaryAdmin()->id,
            'next_follow_up_at' => '2026-06-01 09:00:00',
        ];

        foreach ($values as $field => $value) {
            $lead = $this->freshOpportunity($this->primaryOrg());

            $this->patchJson("/api/v1/leads/{$lead->id}", [$field => $value], $headers)
                ->assertOk();

            $new = json_decode((string) DB::table('audit_logs')
                ->where('entity_type', $lead->getMorphClass())
                ->where('entity_id', (string) $lead->id)
                ->where('action', 'opportunity.updated')
                ->latest('id')
                ->value('new_values'), true);

            $this->assertArrayHasKey($field, $new, "`{$field}` is writable but invisible to the audit trail");
        }
    }

    public function test_a_single_field_edit_does_not_record_the_whole_contract(): void
    {
        // The inverse of the test above. Dumping all eleven fields on every
        // edit makes the reviewer diff the values by hand, which is how the
        // two missing ones stayed missing for so long.
        $lead = $this->freshOpportunity($this->primaryOrg());

        $this->patchJson("/api/v1/leads/{$lead->id}", ['phone' => '0508880002'], $this->headers())
            ->assertOk();

        $new = json_decode((string) DB::table('audit_logs')
            ->where('entity_type', $lead->getMorphClass())
            ->where('entity_id', (string) $lead->id)
            ->where('action', 'opportunity.updated')
            ->latest('id')
            ->value('new_values'), true);

        $this->assertSame(['phone'], array_keys($new));
    }
}
