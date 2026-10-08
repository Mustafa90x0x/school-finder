<?php

namespace Tests\Feature\M06;

use App\Models\Branch;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\ApiTestCase;

/** M06 (لوحة التصميم ص 28–37) — مرآة /api/v1: الشكل، الصلاحيات، النطاق، التحقق، التعارض. */
class M06ApiTest extends ApiTestCase
{
    public function test_overview_summary_and_follower_insights_are_aggregated(): void
    {
        $h = $this->admin();
        $this->getJson('/api/v1/organization/overview-summary', $h)->assertOk()
            ->assertJsonStructure(['data' => ['score', 'items' => [['key', 'label', 'required', 'done', 'weight', 'tab']], 'publish_state', 'pending_changes', 'credentials_needing_review']]);

        $body = $this->getJson('/api/v1/organization/followers/insights', $h)->assertOk()
            ->assertJsonStructure(['data' => ['total', 'recent', 'series' => [['month', 'count']], 'stages', 'branches']])->getContent();
        $this->assertStringNotContainsString('@example.test', $body);
    }

    public function test_basics_patch_is_partial_and_conflict_is_409(): void
    {
        $h = $this->admin();
        $original = $this->getJson('/api/v1/organization/basics', $h)->assertOk()->json('data');

        $this->patchJson('/api/v1/organization/basics', ['legal_name' => 'اسم قانوني'], $h)->assertOk()
            ->assertJsonPath('data.legal_name', 'اسم قانوني')
            ->assertJsonPath('data.name', $original['name']);

        // original قديم + تعديل مختلف لحقل تغيّر = تعارض لا كتابة فوقه.
        $this->primaryOrg()->update(['description' => 'تعديل زميل']);
        $this->patchJson('/api/v1/organization/basics', ['description' => 'تعديلي', 'original' => $original], $h)->assertStatus(409);
        $this->assertSame('تعديل زميل', $this->primaryOrg()->fresh()->description);

        $this->patchJson('/api/v1/organization/basics', ['display_languages' => 'fr'], $h)->assertStatus(422);
    }

    public function test_writes_need_record_permission(): void
    {
        $viewer = $this->userWithPermissions([['module' => 'M06', 'key' => 'm06.screen']], $this->primaryOrg());
        $h = $this->tokenFor($viewer);

        $this->getJson('/api/v1/organization/overview-summary', $h)->assertOk();
        $this->patchJson('/api/v1/organization/basics', ['legal_name' => 'x'], $h)->assertForbidden();
        $this->putJson('/api/v1/organization/admission-policy', ['admission_policy' => 'x'], $h)->assertForbidden();
        $this->postJson('/api/v1/organization/return-review', ['reason' => 'x'], $h)->assertForbidden();
    }

    public function test_branch_public_program_details_and_facility_details(): void
    {
        $h = $this->admin();
        $branch = $this->branch();

        $this->patchJson("/api/v1/organization/branches/{$branch->id}/public", ['public_description' => 'وصف', 'reception_hours' => 'الأحد'], $h)
            ->assertOk()->assertJsonPath('data.public_description', 'وصف');
        $this->getJson("/api/v1/organization/branches/{$branch->id}/public", $h)->assertOk()->assertJsonPath('data.reception_hours', 'الأحد');

        $program = OrganizationProgram::where('organization_id', $this->primaryOrg()->id)->firstOrFail();
        $this->patchJson("/api/v1/organization/programs/{$program->id}/details", ['curriculum' => 'دولي', 'grades' => ['G1', 'G2'], 'admission_status' => 'closed'], $h)
            ->assertOk()->assertJsonPath('data.curriculum', 'دولي')->assertJsonPath('data.grades', ['G1', 'G2'])->assertJsonPath('data.admission_status', 'closed');
        $this->patchJson("/api/v1/organization/programs/{$program->id}/details", ['branch_ids' => [999999]], $h)->assertStatus(422);

        $created = $this->postJson('/api/v1/organization/programs', ['name' => 'جديد', 'stage' => 'middle', 'admission_status' => 'future', 'branch_ids' => [$branch->id]], $h)
            ->assertCreated()->assertJsonPath('data.admission_status', 'future')->json('data.id');
        $this->postJson("/api/v1/organization/programs/{$created}/move", ['direction' => 'up'], $h)->assertOk();

        $facility = \App\Models\OrganizationFacility::where('organization_id', $this->primaryOrg()->id)->firstOrFail();
        $this->patchJson("/api/v1/organization/facilities/{$facility->id}/details", ['kind' => 'service', 'branch_ids' => [$branch->id]], $h)
            ->assertOk()->assertJsonPath('data.kind', 'service')->assertJsonPath('data.branch_ids', [$branch->id]);
    }

    public function test_media_upload_meta_cover_and_review_reply_flag(): void
    {
        Storage::fake('public');
        $h = $this->admin();

        $id = $this->postJson('/api/v1/organization/media/upload', ['file' => UploadedFile::fake()->image('a.jpg'), 'alt_text' => 'وصف'], $h)
            ->assertCreated()->assertJsonPath('data.type', 'photo')->assertJsonPath('data.alt_text', 'وصف')->json('data.id');
        $this->patchJson("/api/v1/organization/media/{$id}/meta", ['title' => 'عنوان'], $h)->assertOk()->assertJsonPath('data.title', 'عنوان');
        $this->postJson("/api/v1/organization/media/{$id}/cover", [], $h)->assertOk()->assertJsonPath('data.is_featured', true);
        $logo = OrganizationMedia::where('organization_id', $this->primaryOrg()->id)->where('type', 'logo')->firstOrFail();
        $this->postJson("/api/v1/organization/media/{$logo->id}/cover", [], $h)->assertStatus(422);

        $review = OrganizationReview::where('organization_id', $this->primaryOrg()->id)->firstOrFail();
        $this->postJson("/api/v1/organization/reviews/{$review->id}/reply", ['reply' => 'شكرًا'], $h)->assertOk()->assertJsonPath('data.reply_text', 'شكرًا');
        $this->postJson("/api/v1/organization/reviews/{$review->id}/flag", ['reason' => 'مخالف'], $h)->assertOk();
        $this->postJson("/api/v1/organization/reviews/{$review->id}/flag", ['reason' => 'مرة أخرى'], $h)->assertStatus(409);
    }

    public function test_review_out_of_branch_scope_is_denied_over_api(): void
    {
        $branches = Branch::where('organization_id', $this->primaryOrg()->id)->orderBy('id')->get();
        $review = OrganizationReview::where('organization_id', $this->primaryOrg()->id)->where('branch_id', $branches[1]->id)->firstOrFail();
        $scoped = $this->branchScopedUser([$branches[0]->id], ['m06.screen', 'm06.record']);

        $this->postJson("/api/v1/organization/reviews/{$review->id}/reply", ['reply' => 'x'], $this->tokenFor($scoped))->assertForbidden();
    }

    public function test_versions_list_show_compare_restore_and_tenant_isolation(): void
    {
        $h = $this->admin();
        $v1 = OrganizationPublishLog::where('organization_id', $this->primaryOrg()->id)->where('action', 'published')->firstOrFail();

        $this->getJson('/api/v1/organization/versions', $h)->assertOk()->assertJsonPath('data.0.has_snapshot', true);
        $this->getJson("/api/v1/organization/versions/{$v1->id}", $h)->assertOk()->assertJsonStructure(['data' => ['snapshot' => ['profile', 'programs', 'media']]]);

        $this->patchJson('/api/v1/organization/basics', ['description' => 'مسودة جديدة'], $h)->assertOk();
        $diff = $this->getJson("/api/v1/organization/versions/{$v1->id}/compare", $h)->assertOk()->json('data.differences');
        $this->assertNotEmpty($diff);

        $this->postJson("/api/v1/organization/versions/{$v1->id}/restore", [], $h)->assertOk()->assertJsonPath('meta.action', 'restored');
        $this->assertSame($v1->snapshot['profile']['description'], $this->primaryOrg()->fresh()->description);

        $rival = $this->rivalTenant(['M06']);
        $this->getJson("/api/v1/organization/versions/{$v1->id}", $this->tokenFor($rival['user']))->assertNotFound();
        $this->postJson("/api/v1/organization/versions/{$v1->id}/restore", [], $this->tokenFor($rival['user']))->assertNotFound();
    }

    public function test_withdraw_and_return_review_over_api(): void
    {
        $h = $this->admin();
        $this->postJson('/api/v1/organization/withdraw-review', [], $h)->assertStatus(409);

        $this->patchJson('/api/v1/organization/basics', ['description' => 'للمراجعة'], $h)->assertOk();
        $this->postJson('/api/v1/organization/submit-review', [], $h)->assertOk();
        $this->postJson('/api/v1/organization/return-review', [], $h)->assertStatus(422);
        $this->postJson('/api/v1/organization/return-review', ['reason' => 'ناقص'], $h)->assertOk()->assertJsonPath('meta.action', 'returned');
        $this->getJson('/api/v1/organization/overview-summary', $h)->assertJsonPath('data.publish_state', 'needs_fix');
    }
}
