<?php

namespace Tests\Feature\M06;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchPublicProfile;
use App\Models\Organization;
use App\Models\OrganizationCredential;
use App\Models\OrganizationFacility;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublicProfile;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use App\Models\User;
use App\Services\OrgDraftService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\ApiTestCase;

/** M06 (لوحة التصميم ص 28–37) — إجراءات الويب الجديدة: القواعد، الصلاحيات، النطاق، التحقق، التدقيق. */
class M06WebActionsTest extends ApiTestCase
{
    private function org(): Organization
    {
        return $this->primaryOrg()->fresh();
    }

    private ?User $screenOnlyUser = null;

    private function screenOnly(): User
    {
        return $this->screenOnlyUser ??= $this->userWithPermissions([['module' => 'M06', 'key' => 'm06.screen']], $this->primaryOrg());
    }

    private function basicsPayload(array $over = []): array
    {
        $org = $this->org();

        return array_merge([
            'name' => $org->name, 'legal_name' => 'شركة المدارس', 'description' => $org->description,
            'display_languages' => 'ar', 'about' => $org->about, 'phone' => $org->phone, 'email' => $org->email,
            'website' => $org->website, 'social_links' => ['https://x.com/demo'], 'city' => 'الرياض', 'address' => $org->address,
        ], $over);
    }

    private function original(): string
    {
        return base64_encode(json_encode(app(\App\Services\OrgProfileService::class)->basicValues($this->org()), JSON_UNESCAPED_UNICODE));
    }

    /* ---------------- S02 البيانات الأساسية ---------------- */

    public function test_basics_save_partially_into_draft_with_field_level_audit(): void
    {
        $license = $this->org()->license_no;
        $this->actingAs($this->primaryAdmin())
            ->post(route('organization.basics.update'), $this->basicsPayload(['description' => 'وصف مختصر جديد', 'original' => $this->original()]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('وصف مختصر جديد', $this->org()->description);
        $this->assertSame($license, $this->org()->license_no, 'حقول غير معروضة في التصميم لا تُمسح');
        $this->assertSame('شركة المدارس', OrganizationPublicProfile::for($this->org()->id)->legal_name);
        $log = AuditLog::where('action', 'org.basics_updated')->latest('id')->firstOrFail();
        $this->assertArrayHasKey('description', (array) $log->new_values);

        $labels = app(OrgDraftService::class)->changes($this->org())->pluck('label');
        $this->assertTrue($labels->contains(__('m06.fields.description')));
    }

    public function test_basics_conflict_is_shown_not_overwritten(): void
    {
        $original = $this->original();
        // مستخدم آخر يغيّر الوصف بعد فتح النموذج.
        $this->org()->update(['description' => 'تعديل زميل']);

        $this->actingAs($this->primaryAdmin())
            ->post(route('organization.basics.update'), $this->basicsPayload(['description' => 'تعديلي', 'original' => $original]))
            ->assertRedirect()->assertSessionHas('m06_conflict');

        $this->assertSame('تعديل زميل', $this->org()->description);
        $this->get(route('organization.index', ['tab' => 'basic']))
            ->assertSee(__('m06.basics.conflict_badge'))->assertSee(__('m06.basics.show_diff'));
    }

    public function test_basics_validation_and_permission(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->post(route('organization.basics.update'), $this->basicsPayload(['name' => '', 'email' => 'not-mail', 'display_languages' => 'fr']))
            ->assertSessionHasErrorsIn('m06', ['name', 'email', 'display_languages']);

        $this->actingAs($this->screenOnly())
            ->post(route('organization.basics.update'), $this->basicsPayload())
            ->assertForbidden();
    }

    public function test_logo_upload_replaces_logo_in_draft(): void
    {
        Storage::fake('public');
        $this->actingAs($this->primaryAdmin())
            ->post(route('organization.logo'), ['logo' => UploadedFile::fake()->image('logo.png', 100, 100)])
            ->assertSessionHasNoErrors();

        $logo = OrganizationMedia::where('organization_id', $this->org()->id)->where('type', 'logo')->orderBy('id')->firstOrFail();
        $this->assertNotNull($logo->file_path);
        Storage::disk('public')->assertExists($logo->file_path);

        $this->post(route('organization.logo'), ['logo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrorsIn('m06', 'logo');
    }

    public function test_credentials_add_remove_and_expiring_one_needs_review(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->post(route('organization.credentials.store'), ['title' => 'شهادة جودة', 'expires_at' => now()->addDays(10)->toDateString()])
            ->assertSessionHasNoErrors();
        $c = OrganizationCredential::where('title', 'شهادة جودة')->firstOrFail();
        $this->assertNull($c->verified_at, 'المؤسسة لا توثّق نفسها');

        $this->get(route('organization.index'))->assertSee('شهادة جودة');

        $this->delete(route('organization.credentials.destroy', $c))->assertSessionHasNoErrors();
        $this->assertModelMissing($c);
        $this->assertDatabaseHas('audit_logs', ['action' => 'org.credential_removed']);

        $this->post(route('organization.credentials.store'), ['title' => ''])->assertSessionHasErrorsIn('m06_credential', 'title');
    }

    /* ---------------- S03 الفروع ---------------- */

    public function test_branch_public_page_is_saved_and_scope_is_enforced(): void
    {
        $branches = Branch::where('organization_id', $this->org()->id)->orderBy('id')->get();
        $photo = OrganizationMedia::where('organization_id', $this->org()->id)->where('type', 'photo')->firstOrFail();

        $this->actingAs($this->primaryAdmin())
            ->patch(route('organization.branches.public', $branches[1]), ['public_description' => 'وصف فرع النخيل', 'reception_hours' => 'الأحد', 'cover_media_id' => $photo->id])
            ->assertSessionHasNoErrors();
        $this->assertSame('وصف فرع النخيل', BranchPublicProfile::where('branch_id', $branches[1]->id)->value('public_description'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'org.branch_public_updated', 'entity_id' => (string) $branches[1]->id]);

        $logo = OrganizationMedia::where('organization_id', $this->org()->id)->where('type', 'logo')->firstOrFail();
        $this->patch(route('organization.branches.public', $branches[1]), ['cover_media_id' => $logo->id])
            ->assertSessionHasErrorsIn('m06_branch_'.$branches[1]->id, 'cover_media_id');

        $scoped = $this->branchScopedUser([$branches[0]->id], ['m06.screen', 'm06.record']);
        $this->actingAs($scoped)
            ->patch(route('organization.branches.public', $branches[1]), ['public_description' => 'خارج النطاق'])
            ->assertForbidden();
        $this->actingAs($scoped)->get(route('organization.index', ['tab' => 'branches']))
            ->assertOk()->assertSee($branches[0]->name)->assertDontSee('وصف فرع النخيل');
    }

    /* ---------------- S04 البرامج ---------------- */

    public function test_program_full_create_update_and_reorder(): void
    {
        $branch = $this->branch();
        $this->actingAs($this->primaryAdmin())
            ->post(route('organization.programs.store'), [
                'name' => 'رياض الأطفال', 'stage' => 'initial', 'curriculum' => 'وطني', 'languages' => 'عربي · إنجليزي',
                'admission_status' => 'future', 'grades' => 'KG1، KG2', 'branch_ids' => [$branch->id], 'is_active' => 1,
            ])->assertSessionHasNoErrors();
        $p = OrganizationProgram::where('name', 'رياض الأطفال')->firstOrFail();
        $this->assertSame(['KG1', 'KG2'], $p->grades);
        $this->assertSame([$branch->id], $p->branch_ids);
        $this->assertSame('future', $p->admission_status);

        $this->patch(route('organization.programs.update', $p), [
            'name' => 'رياض الأطفال KG1–KG2', 'stage' => 'initial', 'admission_status' => 'open', 'grades' => 'KG1', 'branch_ids' => [$branch->id], 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('open', $p->fresh()->admission_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'org.program_updated', 'entity_id' => (string) $p->id]);

        $before = OrganizationProgram::where('organization_id', $this->org()->id)->orderBy('sort')->orderBy('id')->pluck('id')->all();
        $this->post(route('organization.programs.move', $p), ['direction' => 'up'])->assertSessionHasNoErrors();
        $after = OrganizationProgram::where('organization_id', $this->org()->id)->orderBy('sort')->orderBy('id')->pluck('id')->all();
        $this->assertSame(array_search($p->id, $before) - 1, array_search($p->id, $after));

        $this->patch(route('organization.programs.update', $p), ['name' => 'x', 'stage' => 'initial', 'admission_status' => 'bogus'])
            ->assertSessionHasErrorsIn('m06_program_'.$p->id, 'admission_status');
        $this->patch(route('organization.programs.update', $p), ['name' => 'x', 'stage' => 'initial', 'admission_status' => 'open', 'branch_ids' => [999999]])
            ->assertSessionHasErrorsIn('m06_program_'.$p->id, 'branch_ids');
    }

    public function test_admission_policy_is_saved_and_read_only_user_denied(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->post(route('organization.admission-policy'), ['admission_policy' => 'سياسة معلنة'])->assertSessionHasNoErrors();
        $this->assertSame('سياسة معلنة', OrganizationPublicProfile::for($this->org()->id)->admission_policy);
        $this->assertTrue(app(OrgDraftService::class)->changes($this->org())->pluck('label')->contains(__('m06.fields.admission_policy')));

        $this->actingAs($this->screenOnly())->post(route('organization.admission-policy'), ['admission_policy' => 'x'])->assertForbidden();
    }

    /* ---------------- S05 المرافق والخدمات ---------------- */

    public function test_facility_item_update_with_availability_scope(): void
    {
        $facility = OrganizationFacility::where('organization_id', $this->org()->id)->firstOrFail();
        $branch = $this->branch();

        $this->actingAs($this->primaryAdmin())
            ->patch(route('organization.facilities.update', $facility), [
                'name' => 'النقل المدرسي', 'kind' => 'service', 'type' => 'transport', 'status' => 'active', 'status_note' => 'حسب الخط', 'branch_ids' => [$branch->id],
            ])->assertSessionHasNoErrors();
        $f = $facility->fresh();
        $this->assertSame('service', $f->kind);
        $this->assertSame('حسب الخط', $f->status_note);
        $this->get(route('organization.index', ['tab' => 'facilities']))->assertSee('متاح حسب الخط')->assertSee(__('m06.services.transport_title'));

        $this->patch(route('organization.facilities.update', $facility), ['name' => 'x', 'kind' => 'facility', 'type' => 'lab', 'status' => 'unavailable', 'status_note' => 'ignored'])
            ->assertSessionHasNoErrors();
        $this->assertNull($facility->fresh()->status_note, 'ملاحظة الإتاحة لحالة «متاح» فقط');

        $this->patch(route('organization.facilities.update', $facility), ['name' => 'x', 'kind' => 'rocket', 'type' => 'lab', 'status' => 'active'])
            ->assertSessionHasErrorsIn('m06_facility_'.$facility->id, 'kind');
    }

    /* ---------------- S06 الوسائط ---------------- */

    public function test_media_upload_describe_cover_move_and_replace(): void
    {
        Storage::fake('public');
        $this->actingAs($this->primaryAdmin())
            ->post(route('organization.media.upload'), ['file' => UploadedFile::fake()->image('class.jpg'), 'title' => 'الفصول'])
            ->assertSessionHasNoErrors();
        $m = OrganizationMedia::where('title', 'الفصول')->firstOrFail();
        $this->assertSame('photo', $m->type);
        $this->assertNull($m->alt_text);

        $this->patch(route('organization.media.update', $m), ['title' => 'الفصول', 'alt_text' => 'فصل دراسي'])->assertSessionHasNoErrors();
        $this->assertSame('فصل دراسي', $m->fresh()->alt_text);

        $this->post(route('organization.media.cover', $m))->assertSessionHasNoErrors();
        $this->assertTrue($m->fresh()->is_featured);
        $this->assertSame(1, OrganizationMedia::where('organization_id', $this->org()->id)->where('is_featured', true)->count());

        $logo = OrganizationMedia::where('organization_id', $this->org()->id)->where('type', 'logo')->firstOrFail();
        $this->post(route('organization.media.cover', $logo))->assertSessionHasErrorsIn('m06', 'media');

        $this->post(route('organization.media.move', $m), ['direction' => 'up'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'org.media_reordered']);

        $oldPath = $m->fresh()->file_path;
        $this->post(route('organization.media.replace', $m), ['file' => UploadedFile::fake()->image('class2.png')])->assertSessionHasNoErrors();
        $this->assertNotSame($oldPath, $m->fresh()->file_path);
        Storage::disk('public')->assertExists($oldPath); // إصدار منشور قد يشير إليه

        $this->post(route('organization.media.upload'), ['file' => UploadedFile::fake()->create('virus.exe', 5)])
            ->assertSessionHasErrorsIn('m06_upload', 'file');

        $this->get(route('organization.index', ['tab' => 'media']))->assertSee(__('m06.media.draft'))->assertSee(__('m06.media.published'));
    }

    /* ---------------- S08 المراجعات ---------------- */

    public function test_reply_and_flag_review_without_changing_rating(): void
    {
        $review = OrganizationReview::where('organization_id', $this->org()->id)->whereNull('reply_text')->firstOrFail();
        $rating = $review->rating;

        $this->actingAs($this->primaryAdmin())
            ->post(route('organization.reviews.reply', $review), ['reply' => 'شكرًا لكم'])->assertSessionHasNoErrors();
        $this->assertSame('شكرًا لكم', $review->fresh()->reply_text);
        $this->assertSame($rating, $review->fresh()->rating);

        $this->post(route('organization.reviews.flag', $review), ['reason' => 'محتوى مسيء'])->assertSessionHasNoErrors();
        $this->assertNotNull($review->fresh()->flagged_at);
        $this->post(route('organization.reviews.flag', $review), ['reason' => 'مرة ثانية'])->assertSessionHasErrorsIn('m06_flag_'.$review->id, 'flag');
        $this->post(route('organization.reviews.reply', $review), ['reply' => ''])->assertSessionHasErrorsIn('m06_review_'.$review->id, 'reply');

        $this->get(route('organization.index', ['tab' => 'reviews', 'show' => 'flagged']))->assertSee('محتوى')->assertSee(__('m06.reviews.under_review'));
    }

    public function test_review_actions_respect_branch_scope(): void
    {
        $branches = Branch::where('organization_id', $this->org()->id)->orderBy('id')->get();
        $review = OrganizationReview::where('organization_id', $this->org()->id)->where('branch_id', $branches[1]->id)->firstOrFail();
        $before = $review->reply_text;
        $scoped = $this->branchScopedUser([$branches[0]->id], ['m06.screen', 'm06.record']);

        $this->actingAs($scoped)->post(route('organization.reviews.reply', $review), ['reply' => 'رد'])->assertForbidden();
        $this->assertSame($before, $review->fresh()->reply_text);
    }

    /* ---------------- التصدير ---------------- */

    public function test_exports_need_export_permission_and_are_aggregated_for_followers(): void
    {
        $this->actingAs($this->screenOnly())->get(route('organization.reviews.export'))->assertForbidden();
        $this->actingAs($this->screenOnly())->get(route('organization.followers.export'))->assertForbidden();

        $admin = $this->primaryAdmin();
        $csv = $this->actingAs($admin)->get(route('organization.followers.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString(__('m06.followers.export_month'), $csv);
        $this->assertStringNotContainsString('@example.test', $csv, 'لا بيانات اتصال فردية في التصدير');

        $this->get(route('organization.reviews.export'))->assertOk();
        $this->get(route('organization.versions.export'))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'org.followers_exported']);
    }

    /* ---------------- S07/S10 المراجعة والإصدارات ---------------- */

    public function test_withdraw_and_return_for_changes(): void
    {
        $admin = $this->primaryAdmin();
        $this->actingAs($admin)->post(route('organization.basics.update'), $this->basicsPayload(['description' => 'وصف للمراجعة']));
        $this->post(route('organization.submit-review'))->assertSessionHasNoErrors();

        $this->post(route('organization.withdraw-review'))->assertSessionHasNoErrors();
        $this->assertNull($this->org()->review_requested_at);
        $this->assertDatabaseHas('organization_publish_logs', ['action' => 'withdrawn']);
        $this->post(route('organization.withdraw-review'))->assertSessionHasErrorsIn('m06', 'publish');

        $this->post(route('organization.submit-review'))->assertSessionHasNoErrors();
        $this->post(route('organization.return-review'), ['reason' => ''])->assertSessionHasErrorsIn('m06_return', 'reason');
        $this->post(route('organization.return-review'), ['reason' => 'وصف الفرع الثاني غير مكتمل'])->assertSessionHasNoErrors();
        $this->get(route('organization.index', ['tab' => 'publish']))
            ->assertSee(__('m06.pub_states.needs_fix'))->assertSee('وصف الفرع الثاني غير مكتمل');

        // إعادة الإرسال تنهي «تحتاج تعديلًا».
        $this->post(route('organization.submit-review'))->assertSessionHasNoErrors();
        $this->assertNull(OrganizationPublicProfile::for($this->org()->id)->review_returned_at);

        $recordOnly = $this->userWithPermissions([['module' => 'M06', 'key' => 'm06.screen'], ['module' => 'M06', 'key' => 'm06.record']], $this->primaryOrg());
        $this->actingAs($recordOnly)->post(route('organization.return-review'), ['reason' => 'x'])->assertForbidden();
    }

    public function test_publish_keeps_snapshot_and_restore_creates_new_draft_without_deleting_versions(): void
    {
        $admin = $this->primaryAdmin();
        $this->actingAs($admin)->post(route('organization.basics.update'), $this->basicsPayload(['description' => 'الإصدار الثاني']));
        $this->post(route('organization.publish'))->assertSessionHasNoErrors();
        $v2 = OrganizationPublishLog::where('action', 'published')->latest('id')->firstOrFail();
        $this->assertSame('الإصدار الثاني', $v2->snapshot['profile']['description']);
        $this->assertNotEmpty($v2->changes_summary);

        $v1 = OrganizationPublishLog::where('action', 'published')->where('id', '<', $v2->id)->latest('id')->firstOrFail();
        $count = OrganizationPublishLog::count();

        $this->post(route('organization.versions.restore', $v1))->assertSessionHasNoErrors();
        $this->assertSame($v1->snapshot['profile']['description'], $this->org()->description);
        $this->assertSame($count + 1, OrganizationPublishLog::count());
        $this->assertDatabaseHas('organization_publish_logs', ['action' => 'restored', 'source_rev' => $v1->rev]);
        $this->assertTrue(app(OrgDraftService::class)->changes($this->org())->isNotEmpty(), 'الاستعادة تنشئ مسودة تمر بالمراجعة');

        $this->get(route('organization.index', ['tab' => 'publishlog', 'compare' => $v1->id, 'with' => $v2->id]))
            ->assertOk()->assertSee(__('m06.fields.description'))->assertSee('الإصدار الثاني');
        $this->get(route('organization.index', ['tab' => 'publishlog', 'view' => $v2->id]))->assertOk()->assertSee('الإصدار الثاني');

        $noSnap = OrganizationPublishLog::create(['organization_id' => $this->org()->id, 'action' => 'published', 'rev' => 99, 'created_at' => now()]);
        $this->post(route('organization.versions.restore', $noSnap))->assertSessionHasErrorsIn('m06', 'version');

        $this->post(route('organization.submit-review'));
        $this->post(route('organization.versions.restore', $v1))->assertSessionHasErrorsIn('m06', 'version');
    }

    public function test_new_actions_deny_other_organization_records(): void
    {
        $rival = $this->rivalTenant(['M06']);
        $media = OrganizationMedia::where('organization_id', $this->org()->id)->firstOrFail();
        $review = OrganizationReview::where('organization_id', $this->org()->id)->firstOrFail();
        $log = OrganizationPublishLog::where('organization_id', $this->org()->id)->firstOrFail();

        $this->actingAs($rival['user'])->patch(route('organization.media.update', $media), ['alt_text' => 'x'])->assertForbidden();
        $this->actingAs($rival['user'])->post(route('organization.reviews.reply', $review), ['reply' => 'x'])->assertForbidden();
        $this->actingAs($rival['user'])->post(route('organization.versions.restore', $log))->assertForbidden();
        $this->actingAs($rival['user'])->patch(route('organization.branches.public', $this->branch()), ['public_description' => 'x'])->assertForbidden();
    }
}
