<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use App\Services\OrgService;

/**
 * M06 — ملف المؤسسة.
 *
 * ما يُختبر هنا: التبويبات، الاستبدال الكامل للملف، التبديل
 * المطلق (put لا flip)، تعارض النشر بـ 409، وعزل كل مجموعة من
 * المجموعات السبع عن مؤسسة أخرى.
 */
class OrganizationApiTest extends ApiTestCase
{
    /** يملأ ما يطلبه completeness() حتى ينجح النشر. */
    private function makePublishable(Organization $org): void
    {
        $org->forceFill([
            'name' => 'مدرسة كاملة',
            'description' => 'وصف مختصر يُشترط للنشر.',
            'phone' => '0500000001',
            'email' => 'ready@example.test',
            'address' => 'الرياض',
            'website' => 'https://ready.example.test',
        ])->save();
    }

    /* ------------------------------------------------------------------ */
    /* البوابة والتبويبات                                                 */
    /* ------------------------------------------------------------------ */

    public function test_it_requires_a_token(): void
    {
        $this->getJson('/api/v1/organization')->assertStatus(401);
    }

    public function test_it_exposes_ten_tabs_and_defaults_to_overview(): void
    {
        $this->getJson('/api/v1/organization', $this->admin())
            ->assertOk()
            ->assertJsonPath('meta.tab', 'overview')
            ->assertJsonCount(10, 'meta.tabs')
            ->assertJsonStructure([
                'data' => [
                    'organization' => ['id', 'name', 'is_published', 'published_rev', 'can_publish', 'completeness', 'missing'],
                    'totals' => ['branches', 'branches_active', 'programs', 'facilities', 'media', 'reviews', 'followers', 'completeness_percent'],
                    'recent_publish_log' => [['id', 'action', 'rev', 'note', 'author_id', 'author', 'created_at']],
                ],
            ]);
    }

    public function test_the_overview_tab_does_not_ship_all_seven_collections(): void
    {
        $body = $this->getJson('/api/v1/organization?tab=overview', $this->admin())
            ->assertOk()
            ->json('data');

        // بطاقة، لا تفريغ الشاشة. شاشة الويب تبني التبويبات السبعة
        // كلها لتناسب تبويباً واحداً.
        $this->assertSame(['organization', 'totals', 'recent_publish_log'], array_keys($body));
    }

    public function test_every_tab_is_reachable(): void
    {
        $tabs = [
            'overview', 'basic', 'branches', 'programs', 'facilities',
            'media', 'publish', 'reviews', 'followers', 'publishlog',
        ];

        foreach ($tabs as $tab) {
            $this->getJson('/api/v1/organization?tab='.$tab, $this->admin())
                ->assertOk()
                ->assertJsonPath('meta.tab', $tab);
        }
    }

    public function test_an_unknown_tab_is_rejected_rather_than_defaulted(): void
    {
        // الويب يهدّ إلى overview ويخفي الخطأ. عميل يمرّر tab=s99
        // ويقبل ردّاً يخصّ overview يعرض بيانات صادحة خاطئة.
        $this->getJson('/api/v1/organization?tab=s99', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_filter')
            ->assertJsonPath('errors.0.field', 'tab');
    }

    public function test_filters_expose_the_closed_vocabulary(): void
    {
        $this->getJson('/api/v1/organization/filters', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.stages', OrgService::stages())
            ->assertJsonPath('data.review_statuses.pending.color', 'amber')
            ->assertJsonPath('data.facility_statuses.active.color', 'green')
            ->assertJsonCount(11, 'data.facility_types')
            ->assertJsonPath('data.publish.required_fields', [
                'name', 'description', 'phone', 'email', 'address', 'website',
            ]);
    }

    public function test_a_record_level_user_cannot_write_but_sees_the_gate(): void
    {
        $headers = $this->tokenFor($this->userWithPermissions(
            [['module' => 'M06', 'key' => 'm06.screen']],
            $this->primaryOrg(),
        ));

        $this->getJson('/api/v1/organization?tab=branches', $headers)
            ->assertOk()
            ->assertJsonPath('meta.can_write', false);

        $this->postJson('/api/v1/organization/branches', [
            'name' => 'فرع ممنوع',
            'code' => 'X1',
        ], $headers)->assertStatus(403);
    }

    /* ------------------------------------------------------------------ */
    /* الملف الأساسي: استبدال كامل                                        */
    /* ------------------------------------------------------------------ */

    public function test_profile_update_replaces_every_field(): void
    {
        $this->putJson('/api/v1/organization/profile', [
            'name' => 'مدرسة معدّلة',
            'tagline' => 'شعار',
            'about' => 'نبذة',
            'description' => 'وصف المؤسسة',
            'license_no' => 'LIC-9',
            'founded_year' => 1998,
            'accreditation' => 'اعتماد',
            'address' => 'جدة',
            'website' => 'https://new.example.test',
            'phone' => '0500000009',
            'email' => 'new@example.test',
        ], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.name', 'مدرسة معدّلة')
            ->assertJsonPath('data.description', 'وصف المؤسسة')
            ->assertJsonPath('data.founded_year', 1998)
            ->assertJsonPath('meta.replaced_whole_profile', true);

        $this->assertDatabaseHas('organizations', [
            'id' => $this->primaryOrg()->id,
            'name' => 'مدرسة معدّلة',
            'license_no' => 'LIC-9',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.profile_updated',
            'module' => 'M06',
        ]);
    }

    public function test_an_omitted_profile_field_is_cleared_not_kept(): void
    {
        $this->putJson('/api/v1/organization/profile', [
            'name' => 'اسم فقط',
        ], $this->admin())->assertOk();

        $org = $this->primaryOrg()->fresh();

        $this->assertSame('اسم فقط', $org->name);
        //null لا القيمة السابقة: updateProfile يكتب ?-null.
        $this->assertNull($org->tagline);
        $this->assertNull($org->about);
    }

    public function test_the_profile_endpoint_refuses_to_write_identity_columns(): void
    {
        $original = $this->primaryOrg();

        $this->putJson('/api/v1/organization/profile', [
            'name' => 'still mine',
            // ليست في قاعدة التحقق، فتُهمَل بصمت. لولا ذلك لكان
            // القبول الصامت باباً لتغيير slug/status بلا أثر.
            'slug' => 'hijacked',
            'status' => 'suspended',
        ], $this->admin())->assertOk();

        $fresh = $original->fresh();
        $this->assertSame($original->slug, $fresh->slug);
        $this->assertNotSame('suspended', $fresh->status);
    }

    public function test_the_profile_endpoint_cannot_touch_publish_state(): void
    {
        $before = $this->primaryOrg()->fresh();

        // is_published ليس حقلاً للملف: النشر له مسار له أثره وسجله.
        $this->putJson('/api/v1/organization/profile', [
            'name' => 'مدرسة',
            'is_published' => true,
            'published_rev' => 99,
        ], $this->admin())->assertOk();

        $after = $before->fresh();
        $this->assertSame((bool) $before->is_published, (bool) $after->is_published);
        $this->assertSame((int) $before->published_rev, (int) $after->published_rev);
    }

    public function test_a_missing_name_is_rejected(): void
    {
        $this->putJson('/api/v1/organization/profile', ['tagline' => 'بلا اسم'], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'name');
    }

    public function test_the_api_can_now_supply_every_publish_requirement_by_itself(): void
    {
        // C-M06-1: `description` ضمن required_fields ولم يكن له مسار
        // كتابة، فكان لازم forceFill (كما في makePublishable) لنشر
        // أي مؤسسة خارج الديمو. هذا يثبت أن الحقل صار يُحفظ ثم
        // يُنشر عبر الـ API وحده: لا DB، لا seed.
        $rival = $this->rivalTenant(['M06']);
        $headers = $this->tokenFor($rival['user']);

        $this->putJson('/api/v1/organization/profile', [
            'name' => 'مدرسة عبر الـAPI',
            'description' => 'وصف يُكتب من العميل',
            'phone' => '0500000042',
            'email' => 'api-only@example.test',
            'address' => 'الرياض',
            'website' => 'https://api-only.example.test',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.description', 'وصف يُكتب من العميل')
            // ما زال ينقصه الفرع والبرنامج: النسبة تحت 100.
            ->assertJsonPath('data.can_publish', false);

        $this->postJson('/api/v1/organization/branches', ['name' => 'فرع', 'code' => 'API'], $headers)->assertCreated();
        $this->postJson('/api/v1/organization/programs', ['name' => 'برنامج', 'stage' => 'initial'], $headers)->assertCreated();

        $this->postJson('/api/v1/organization/publish', [], $headers)->assertOk();

        $this->assertDatabaseHas('organizations', [
            'id' => $rival['org']->id,
            'description' => 'وصف يُكتب من العميل',
            'is_published' => true,
        ]);
    }

    public function test_an_omitted_description_is_cleared_not_kept(): void
    {
        // الاستبدال الكامل يشمل description أيضاً: إغفاله يمسحه،
        // وإلا تبقى قديمة تُكسب المؤسة جاهزية بلاأساس.
        $org = $this->primaryOrg();
        $org->forceFill(['description' => 'وصف قديم'])->save();

        $this->putJson('/api/v1/organization/profile', ['name' => 'بلا وصف'], $this->admin())->assertOk();

        $this->assertNull($org->fresh()->description);
    }

    /* ------------------------------------------------------------------ */
    /* الفروع: put لا flip                                                */
    /* ------------------------------------------------------------------ */

    public function test_a_branch_is_created_with_a_location_header(): void
    {
        $response = $this->postJson('/api/v1/organization/branches', [
            'name' => 'فرع الملز',
            'code' => 'mlz',
        ], $this->admin())->assertCreated();

        $id = $response->json('data.id');
        $this->assertStringContainsString('/api/v1/organization/branches/'.$id, $response->headers->get('Location'));
        // الخدمة تُكبّر الرمز: 'mlz' و 'MLZ' فرع واحد.
        $this->assertSame('MLZ', $response->json('data.code'));
        $this->assertTrue($response->json('data.is_active'));
    }

    public function test_branch_active_is_set_absolutely_not_flipped(): void
    {
        $branch = $this->branch();

        $this->assertTrue((bool) $branch->is_active);

        $this->patchJson('/api/v1/organization/branches/'.$branch->id, ['is_active' => false], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        // إرسال الحالة نفسها لا يقلب: طلب زائل بلا أثر.
        $this->patchJson('/api/v1/organization/branches/'.$branch->id, ['is_active' => false], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->patchJson('/api/v1/organization/branches/'.$branch->id, ['is_active' => true], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
    }

    public function test_a_no_op_toggle_writes_no_audit_row(): void
    {
        $branch = $this->branch();
        $url = '/api/v1/organization/branches/'.$branch->id;

        $this->patchJson($url, ['is_active' => false], $this->admin())->assertOk();
        $after = AuditLog::where('action', 'org.branch_toggled')->count();

        $this->patchJson($url, ['is_active' => false], $this->admin())->assertOk();

        $this->assertSame($after, AuditLog::where('action', 'org.branch_toggled')->count());
    }

    public function test_toggling_a_branch_requires_the_flag(): void
    {
        // لا 'toggle' ضمني: عميل نسي الحقل لا يقلب شيئاً بالصدفة.
        $this->patchJson('/api/v1/organization/branches/'.$this->branch()->id, [], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'is_active');
    }

    public function test_a_non_numeric_branch_id_is_not_a_route(): void
    {
        $this->getJson('/api/v1/organization/branches/abc', $this->admin())->assertStatus(404);
    }

    /* ------------------------------------------------------------------ */
    /* البرامج والمرافق                                                    */
    /* ------------------------------------------------------------------ */

    public function test_a_program_is_created_and_absolutely_deactivated(): void
    {
        $id = $this->postJson('/api/v1/organization/programs', [
            'name' => 'برنامج ثانوي',
            'stage' => 'secondary',
        ], $this->admin())->assertCreated()->json('data.id');

        $this->patchJson('/api/v1/organization/programs/'.$id, ['is_active' => false], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->patchJson('/api/v1/organization/programs/'.$id, ['is_active' => false], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
    }

    public function test_an_unknown_program_stage_is_rejected(): void
    {
        $this->postJson('/api/v1/organization/programs', [
            'name' => 'برنامج',
            'stage' => 'kindergarten',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'stage');

        $this->assertSame(0, OrganizationProgram::where('stage', 'kindergarten')->count());
    }

    public function test_a_facility_status_is_set_from_the_closed_list(): void
    {
        $id = $this->postJson('/api/v1/organization/facilities', [
            'name' => 'مختبر',
            'type' => 'lab',
            'status' => 'active',
        ], $this->admin())->assertCreated()->json('data.id');

        $this->patchJson('/api/v1/organization/facilities/'.$id, ['status' => 'maintenance'], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'maintenance');

        $this->patchJson('/api/v1/organization/facilities/'.$id, ['status' => 'broken'], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'status');

        $this->assertSame('maintenance', OrganizationFacility::find($id)->status);
    }

    /* ------------------------------------------------------------------ */
    /* الوسائط                                                             */
    /* ------------------------------------------------------------------ */

    public function test_featuring_a_media_item_demotes_the_previous_one(): void
    {
        // البذور تضع الشعار مميّزاً؛ نبحث عنه لا عن "أول صف".
        $first = OrganizationMedia::where('organization_id', $this->primaryOrg()->id)
            ->where('is_featured', true)
            ->firstOrFail();

        $second = $this->postJson('/api/v1/organization/media', [
            'type' => 'photo',
            'url' => 'https://cdn.example.test/2.jpg',
            'is_featured' => true,
        ], $this->admin())->assertCreated()->json('data.id');

        // تمييز واحد لا اثنان. القاعدة في addMedia لا في المتحكم،
        // والاختبار يثبّت أنها تُحترم.
        $this->assertFalse((bool) $first->fresh()->is_featured);
        $this->assertTrue((bool) OrganizationMedia::find($second)->is_featured);
        $this->assertSame(1, OrganizationMedia::where('organization_id', $this->primaryOrg()->id)
            ->where('is_featured', true)->count());
    }

    public function test_media_is_deleted_with_a_confirmed_body(): void
    {
        $id = $this->postJson('/api/v1/organization/media', [
            'type' => 'video',
            'url' => 'https://cdn.example.test/v.mp4',
        ], $this->admin())->assertCreated()->json('data.id');

        $this->deleteJson('/api/v1/organization/media/'.$id, [], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('meta.deleted', true);

        $this->assertDatabaseMissing('organization_media', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'org.media_removed']);
    }

    /* ------------------------------------------------------------------ */
    /* المراجعات: الاعتماد لا يحدث عند الإنشاء                             */
    /* ------------------------------------------------------------------ */

    public function test_a_new_review_is_pending_and_ignores_a_status_field(): void
    {
        $response = $this->postJson('/api/v1/organization/reviews', [
            'reviewer_name' => 'ولي أمر',
            'rating' => 5,
            'comment' => 'ممتاز',
            // تحقّق من الاعتماد ذاتها.
            'status' => 'approved',
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->assertNull($response->json('data.reviewed_by'));
        $this->assertNull($response->json('data.reviewed_at'));
    }

    public function test_moderation_stamps_the_moderator_and_the_time(): void
    {
        $id = $this->postJson('/api/v1/organization/reviews', [
            'reviewer_name' => 'مشرف',
            'rating' => 4,
        ], $this->admin())->assertCreated()->json('data.id');

        $this->patchJson('/api/v1/organization/reviews/'.$id.'/status', ['status' => 'approved'], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.reviewed_by', $this->primaryAdmin()->id);

        $this->assertNotNull(OrganizationReview::find($id)->reviewed_at);
    }

    public function test_re_moderating_to_the_same_status_writes_nothing(): void
    {
        $id = $this->postJson('/api/v1/organization/reviews', [
            'reviewer_name' => 'مشرف',
            'rating' => 3,
        ], $this->admin())->assertCreated()->json('data.id');

        $url = '/api/v1/organization/reviews/'.$id.'/status';

        $this->patchJson($url, ['status' => 'approved'], $this->admin())->assertOk();
        $after = AuditLog::where('action', 'org.review_status')->count();

        $this->patchJson($url, ['status' => 'approved'], $this->admin())->assertOk();

        $this->assertSame($after, AuditLog::where('action', 'org.review_status')->count());
    }

    public function test_a_rating_outside_one_to_five_is_rejected(): void
    {
        $this->postJson('/api/v1/organization/reviews', [
            'reviewer_name' => 'مبالغ',
            'rating' => 9,
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'rating');
    }

    public function test_reviews_can_be_filtered_by_a_known_status(): void
    {
        $this->getJson('/api/v1/organization?tab=reviews&status=approved', $this->admin())
            ->assertOk()
            ->assertJsonStructure(['data' => ['reviews', 'distribution']]);
    }

    public function test_an_unknown_review_status_is_a_filter_error(): void
    {
        $this->getJson('/api/v1/organization?tab=reviews&status=nonsense', $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'status');
    }

    public function test_the_review_distribution_covers_every_status_not_just_the_filtered_one(): void
    {
        $all = $this->getJson('/api/v1/organization?tab=reviews', $this->admin())
            ->assertOk()
            ->json('data.distribution');

        $filtered = $this->getJson('/api/v1/organization?tab=reviews&status=approved', $this->admin())
            ->assertOk()
            ->json('data.distribution');

        // التصفية تغيّر القائمة المعروضة لا العدّاد. لو اشتُقّ
        // التوزيع من الاستعلام المُصفّى لانهار إلى حالة واحدة مع
        // كل ضغطة تصفية.
        $this->assertSame($all, $filtered);
        $this->assertArrayHasKey('pending', $all);
        $this->assertArrayHasKey('approved', $all);
        $this->assertSame(
            OrganizationReview::where('organization_id', $this->primaryOrg()->id)->count(),
            array_sum($all),
        );
    }

    /* ------------------------------------------------------------------ */
    /* المتابعون                                                          */
    /* ------------------------------------------------------------------ */

    public function test_a_follower_defaults_to_the_other_source(): void
    {
        $this->postJson('/api/v1/organization/followers', [
            'name' => 'مهتم',
            'contact' => '0550000000',
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.source', 'other');

        $this->postJson('/api/v1/organization/followers', [
            'name' => 'مهتم',
            'contact' => '0550000001',
            'source' => 'referral',
        ], $this->admin())
            ->assertCreated()
            ->assertJsonPath('data.source', 'referral');
    }

    public function test_an_unknown_follower_source_is_rejected(): void
    {
        $this->postJson('/api/v1/organization/followers', [
            'name' => 'مهتم',
            'contact' => '0550000002',
            'source' => 'carrier-pigeon',
        ], $this->admin())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'source');
    }

    public function test_a_follower_is_removed(): void
    {
        $id = $this->postJson('/api/v1/organization/followers', [
            'name' => 'يرحل',
            'contact' => '0550000003',
        ], $this->admin())->assertCreated()->json('data.id');

        $this->deleteJson('/api/v1/organization/followers/'.$id, [], $this->admin())->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'org.follower_removed']);
    }

    /* ------------------------------------------------------------------ */
    /* النشر: 409 لا 422                                                  */
    /* ------------------------------------------------------------------ */

    public function test_publishing_an_incomplete_org_is_a_409_conflict(): void
    {
        $rival = $this->rivalTenant(['M06']);

        // نقص الجاهزية تعارض حالة: الردّ 409 يخبر العميل "أكمل
        // البيانات"، وردّ 422 كان سيقول "صحّح payload" وهو نصيحة
        // خاطئة تماماً لطلب سليم.
        $this->postJson('/api/v1/organization/publish', [], $this->tokenFor($rival['user']))
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::ORG_NOT_READY_TO_PUBLISH)
            ->assertJsonPath('errors.0.field', 'publish');

        $this->assertFalse((bool) $rival['org']->fresh()->is_published);
    }

    public function test_the_conflict_names_every_missing_requirement(): void
    {
        $rival = $this->rivalTenant(['M06']);
        $headers = $this->tokenFor($rival['user']);

        $message = $this->postJson('/api/v1/organization/publish', [], $headers)
            ->assertStatus(409)
            ->json('errors.0.messages.0');

        // rivalTenant يبني فرعاً، فيبقى الناقص البنيوي هو البرنامج
        // وحقول الملف. الرسالة تسمّي كل سبب بنصّه لا برمز.
        $this->assertStringContainsString(__('messages.org.required_active_program'), $message);
        $this->assertStringContainsString(__('messages.org.field_phone'), $message);
        $this->assertStringNotContainsString(__('messages.org.required_active_branch'), $message);
    }

    public function test_a_complete_org_publishes_and_bumps_the_revision(): void
    {
        $org = $this->primaryOrg();
        $this->makePublishable($org);
        $before = (int) $org->published_rev;

        $this->postJson('/api/v1/organization/publish', ['note' => 'إطلاق'], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_published', true)
            ->assertJsonPath('data.published_rev', $before + 1)
            ->assertJsonPath('meta.action', 'published');

        $this->assertDatabaseHas('organization_publish_logs', [
            'organization_id' => $org->id,
            'action' => 'published',
            'rev' => $before + 1,
            'note' => 'إطلاق',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'org.published',
            'module' => 'M06',
        ]);
    }

    public function test_publishing_requires_an_active_branch_and_program(): void
    {
        $rival = $this->rivalTenant(['M06']);
        $this->makePublishable($rival['org']);

        // كل الحقول موجودة الآن، فيبقى الناقص البنيوي.
        $this->postJson('/api/v1/organization/publish', [], $this->tokenFor($rival['user']))
            ->assertStatus(409);

        $headers = $this->tokenFor($rival['user']);
        $this->postJson('/api/v1/organization/branches', [
            'name' => 'فرع',
            'code' => 'RB',
        ], $headers)->assertCreated();
        $this->postJson('/api/v1/organization/programs', [
            'name' => 'برنامج',
            'stage' => 'initial',
        ], $headers)->assertCreated();

        $this->postJson('/api/v1/organization/publish', [], $headers)->assertOk();
    }

    public function test_deactivating_every_branch_makes_publishing_impossible_again(): void
    {
        $org = $this->primaryOrg();
        $this->makePublishable($org);
        $this->postJson('/api/v1/organization/publish', [], $this->admin())->assertOk();
        $this->postJson('/api/v1/organization/unpublish', [], $this->admin())->assertOk();

        foreach (Branch::where('organization_id', $org->id)->get() as $branch) {
            $this->patchJson('/api/v1/organization/branches/'.$branch->id, ['is_active' => false], $this->admin())
                ->assertOk();
        }

        $this->postJson('/api/v1/organization/publish', [], $this->admin())->assertStatus(409);
    }

    public function test_unpublishing_an_unpublished_org_is_a_409(): void
    {
        $rival = $this->rivalTenant(['M06']);
        $this->makePublishable($rival['org']);

        $this->postJson('/api/v1/organization/unpublish', [], $this->tokenFor($rival['user']))
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', ErrorCode::IMMUTABLE_STATE);
    }

    public function test_unpublishing_keeps_the_revision_and_keeps_the_timestamp(): void
    {
        $this->makePublishable($this->primaryOrg());
        $this->postJson('/api/v1/organization/publish', [], $this->admin())->assertOk();

        $published = $this->primaryOrg()->fresh();
        $rev = (int) $published->published_rev;

        $this->postJson('/api/v1/organization/unpublish', ['note' => 'توقف'], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.is_published', false)
            ->assertJsonPath('meta.rev', $rev);

        $after = $this->primaryOrg()->fresh();
        // السحب أثر لا نسخة: لا يزيد الرقم ولا يمحو تاريخ آخر نشر.
        $this->assertSame($rev, (int) $after->published_rev);
        $this->assertTrue($after->published_at->equalTo($published->published_at));
    }

    public function test_the_publish_log_tab_and_show_agree_on_the_author(): void
    {
        $this->makePublishable($this->primaryOrg());
        $this->postJson('/api/v1/organization/publish', [], $this->admin())->assertOk();

        $listed = $this->getJson('/api/v1/organization?tab=publishlog', $this->admin())
            ->assertOk()
            ->json('data.0');

        $this->assertSame('published', $listed['action']);
        $this->assertSame($this->primaryAdmin()->id, $listed['author_id']);
        $this->assertSame($this->primaryAdmin()->id, $listed['author']['id']);

        $shown = $this->getJson('/api/v1/organization/publish-log/'.$listed['id'], $this->admin())
            ->assertOk()
            ->json('data');

        $this->assertSame($listed['id'], $shown['id']);
        $this->assertSame($listed['author_id'], $shown['author_id']);
    }

    public function test_the_publish_tab_separates_the_percent_from_the_reasons(): void
    {
        $this->getJson('/api/v1/organization?tab=publish', $this->admin())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'organization',
                    'completeness_percent',
                    'missing',
                    'is_published',
                    'published_rev',
                ],
            ]);
    }

    /* ------------------------------------------------------------------ */
    /* العزل                                                              */
    /* ------------------------------------------------------------------ */

    public function test_every_collection_rejects_a_rival_record_with_404(): void
    {
        $rival = $this->rivalTenant(['M06']);
        $headers = $this->admin();

        $rivalOrgId = (int) $rival['org']->id;
        $rival['branch']->update(['is_active' => true]);

        $branch = Branch::where('organization_id', $rivalOrgId)->firstOrFail();
        $program = OrganizationProgram::create([
            'organization_id' => $rival['org']->id,
            'name' => 'برنامج منافس',
            'stage' => 'initial',
        ]);
        $facility = OrganizationFacility::create([
            'organization_id' => $rival['org']->id,
            'name' => 'مرفق منافس',
            'type' => 'lab',
            'status' => 'active',
        ]);
        $media = OrganizationMedia::create([
            'organization_id' => $rival['org']->id,
            'type' => 'photo',
            'url' => 'https://rival.test/x.jpg',
        ]);
        $review = OrganizationReview::create([
            'organization_id' => $rival['org']->id,
            'reviewer_name' => 'منافس',
            'rating' => 1,
            'status' => 'pending',
        ]);
        $log = OrganizationPublishLog::create([
            'organization_id' => $rival['org']->id,
            'action' => 'published',
            'rev' => 1,
            'created_by' => $rival['user']->id,
        ]);

        $cases = [
            ["branches/{$branch->id}", 'PATCH', ['is_active' => false]],
            ["programs/{$program->id}", 'PATCH', ['is_active' => false]],
            ["facilities/{$facility->id}", 'PATCH', ['status' => 'maintenance']],
            ["media/{$media->id}", 'DELETE', []],
            ["reviews/{$review->id}/status", 'PATCH', ['status' => 'approved']],
            ["publish-log/{$log->id}", 'GET', []],
        ];

        foreach ($cases as [$path, $method, $body]) {
            $this->json($method, '/api/v1/organization/'.$path, $body, $headers)
                ->assertStatus(404)
                ->assertJsonPath('errors.0.code', 'not_found');
        }

        // ولا تغيير في أيٍّ منها. المرفق يُقاس بـ status لا
        // is_active: جدوله لا يcarry عمود تفعيل.
        $this->assertTrue((bool) $branch->fresh()->is_active);
        $this->assertTrue((bool) $program->fresh()->is_active);
        $this->assertSame('active', $facility->fresh()->status);
        // مرفق يقكس status: no is_active column on that table.
        $this->assertSame('pending', $review->fresh()->status);
    }

    public function test_reads_never_include_a_rival_collection(): void
    {
        $rival = $this->rivalTenant(['M06']);

        // الموارد لا تحمل organization_id في تمثيلها، فالعزل لا
        // يُثبَت بغياب الحقل — بل بغياب كل صفّ من صفوف المؤسسة
        // الأخرى.
        foreach (['branches', 'programs', 'facilities', 'media', 'followers', 'publishlog'] as $tab) {
            $ids = collect($this->getJson('/api/v1/organization?tab='.$tab, $this->admin())
                ->assertOk()
                ->json('data'))->pluck('id')->all();

            $rivalIds = $this->rivalIdsFor($tab, (int) $rival['org']->id);

            $this->assertNotEmpty($ids, $tab.' يجب أن يعيد صفوفاً نحن من يملكها');
            $this->assertSame([], array_values(array_intersect($ids, $rivalIds)), $tab);
        }
    }

    public function test_the_publish_tab_and_organization_are_ours_only(): void
    {
        $rival = $this->rivalTenant(['M06']);
        $rival['org']->forceFill(['name' => 'Rival Renamed'])->save();

        $this->getJson('/api/v1/organization?tab=basic', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.id', $this->primaryOrg()->id)
            ->assertJsonMissing(['name' => 'Rival Renamed']);
    }

    /* ------------------------------------------------------------------ */
    /* ازدواجية S01 مع أعمدة organizations                             */
    /* ------------------------------------------------------------------ */

    public function test_it_reports_the_column_value_while_no_setting_was_adopted(): void
    {
        // القاعدة: لا تُبنى قراءة على قيمة لم يضغطها أحد. من لم يعتمد
        // الإعداد يقرأ العمود، فيبقى سلوكه قبل وجود الازدواجية.
        $this->assertSame('Asia/Riyadh', $this->primaryOrg()->timezone);
        $this->assertDatabaseMissing('organization_settings', [
            'organization_id' => $this->primaryOrg()->id,
            'key' => 'org_timezone',
        ]);

        $this->getJson('/api/v1/organization?tab=basic', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Riyadh');
    }

    public function test_an_adopted_s01_timezone_reaches_the_organization_payload(): void
    {
        // كان العمود بلا كاتب بعد الإنشاء: OrgService لا يمسّه، فمسؤول
        // يضبط المنطقة الزمنية في M11 ويقرأ الـ API القديمة.وليس
        // ترجيح مصدرين، بل حقل لا يمكن تغييره معروض كأنه قابل.
        $this->putJson('/api/v1/settings/s01', [
            'org_timezone' => 'Asia/Dubai',
            'org_locale' => 'en',
        ], $this->admin())->assertOk();

        // العمود لم يتحرّك — وهذا هو الشاهد.
        $this->assertSame('Asia/Riyadh', $this->primaryOrg()->fresh()->timezone);

        $this->getJson('/api/v1/organization?tab=basic', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.timezone', 'Asia/Dubai')
            ->assertJsonPath('data.locale', 'en');
    }

    public function test_the_collected_admin_contact_phone_is_published(): void
    {
        // كان `admin_contact_phone` يُكتب في شاشة الإعدادات ولا يقرأه
        // أحد: قيمة تُطلب من المستخدم ثم تسقط عند أول حفظ.
        $this->getJson('/api/v1/organization?tab=basic', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.admin_contact_phone', null);

        $this->putJson('/api/v1/settings/s01', [
            'admin_contact_phone' => '0500000000',
        ], $this->admin())->assertOk();

        $this->getJson('/api/v1/organization?tab=basic', $this->admin())
            ->assertOk()
            ->assertJsonPath('data.admin_contact_phone', '0500000000')
            // مستقلّ عن هاتف المدرسة: حقلا مختلفان.
            ->assertJsonPath('data.phone', $this->primaryOrg()->phone);
    }

    private function rivalIdsFor(string $tab, int $rivalOrgId): array
    {
        return match ($tab) {
            'branches' => Branch::where('organization_id', $rivalOrgId)->pluck('id')->all(),
            'programs' => OrganizationProgram::where('organization_id', $rivalOrgId)->pluck('id')->all(),
            'facilities' => OrganizationFacility::where('organization_id', $rivalOrgId)->pluck('id')->all(),
            'media' => OrganizationMedia::where('organization_id', $rivalOrgId)->pluck('id')->all(),
            'followers' => OrganizationFollower::where('organization_id', $rivalOrgId)->pluck('id')->all(),
            'publishlog' => OrganizationPublishLog::where('organization_id', $rivalOrgId)->pluck('id')->all(),
            default => [],
        };
    }
}
