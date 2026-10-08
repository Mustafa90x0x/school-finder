<?php

namespace Tests\Feature\M11;

use App\Models\AdmissionFormField;
use App\Models\DataImport;
use App\Models\DataRequest;
use App\Models\OrganizationSetting;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Api\ApiTestCase;

/** M11 — /api/v1/settings/pages + حقول القبول + الاستيراد + طلبات البيانات + التكاملات. */
class SettingsPagesApiTest extends ApiTestCase
{
    public function test_pages_index_and_show(): void
    {
        $this->getJson('/api/v1/settings/pages')->assertStatus(401);

        $this->getJson('/api/v1/settings/pages', $this->admin())
            ->assertOk()
            ->assertJsonCount(11, 'data.pages')
            ->assertJsonPath('data.pages.0.key', 'org')
            ->assertJsonPath('data.legacy_tabs.s03', 'leads')
            ->assertJsonPath('meta.can_manage', true);

        $show = $this->getJson('/api/v1/settings/pages/attribution', $this->admin())->assertOk();
        $model = collect($show->json('data.rows'))->firstWhere('key', 'model');
        $this->assertTrue($model['needs_decision']);

        $this->getJson('/api/v1/settings/pages/structure', $this->admin())->assertOk()->assertJsonPath('data.items.0.kind', 'branch');
        $this->getJson('/api/v1/settings/pages/nope', $this->admin())->assertNotFound();

        // المجموعات القديمة لم تتغير.
        $this->getJson('/api/v1/settings/groups', $this->admin())->assertOk()->assertJsonCount(11, 'data.groups');
    }

    public function test_partial_patch_and_conflict(): void
    {
        $orgId = $this->primaryOrg()->id;

        $this->patchJson('/api/v1/settings/pages/leads', ['close_reasons' => ['اختار مدرسة أخرى', 'لا استجابة']], $this->admin())
            ->assertOk()
            ->assertJsonPath('data.saved.close_reasons', ['اختار مدرسة أخرى', 'لا استجابة']);
        $this->assertSame('p_leads', OrganizationSetting::where('organization_id', $orgId)->where('key', 'close_reasons')->value('group'));

        OrganizationSetting::where('organization_id', $orgId)->where('key', 'close_reasons')->update(['updated_at' => now()->addMinute()]);
        $this->patchJson('/api/v1/settings/pages/leads', ['close_reasons' => ['x'], 'loaded_at' => now()->timestamp], $this->admin())
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', 'settings_conflict')
            ->assertJsonPath('meta.conflicts.close_reasons.mine', ['x']);

        $this->patchJson('/api/v1/settings/pages/leads', ['first_response_hours' => 'abc'], $this->admin())->assertStatus(422);
        $this->patchJson('/api/v1/settings/pages/leads', ['bogus' => 1], $this->admin())->assertStatus(422);
    }

    public function test_writes_require_settings_manage(): void
    {
        $user = $this->userWithPermissions([['module' => 'M11', 'key' => 'm11.screen']], $this->primaryOrg());
        $headers = $this->tokenFor($user);

        $this->getJson('/api/v1/settings/pages/org', $headers)->assertOk()->assertJsonPath('meta.can_manage', false);
        $this->getJson('/api/v1/settings/pages/security', $headers)->assertForbidden();
        $this->patchJson('/api/v1/settings/pages/org', ['currency' => 'SAR'], $headers)->assertForbidden();
        $this->postJson('/api/v1/settings/admission-fields', ['name' => 'x', 'kind' => 'text'], $headers)->assertForbidden();
        $this->postJson('/api/v1/settings/data-requests', ['type' => 'correction', 'opportunity_id' => 1, 'reason' => 'x'], $headers)->assertForbidden();
        $this->assertFalse(OrganizationSetting::where('key', 'currency')->where('value', '"SAR"')->exists());
    }

    public function test_admission_fields_crud_and_isolation(): void
    {
        $id = $this->postJson('/api/v1/settings/admission-fields', ['name' => 'اللغة الثانية', 'kind' => 'list'], $this->admin())
            ->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/settings/admission-fields/{$id}", ['is_required' => true], $this->admin())->assertOk()->assertJsonPath('data.is_required', true);
        $this->patchJson("/api/v1/settings/admission-fields/{$id}", ['kind' => 'bogus'], $this->admin())->assertStatus(422);

        $rival = $this->rivalTenant(['M11']);
        $this->patchJson("/api/v1/settings/admission-fields/{$id}", ['is_required' => false], $this->tokenFor($rival['user']))->assertNotFound();
        $this->deleteJson("/api/v1/settings/admission-fields/{$id}", [], $this->admin())->assertOk();
        $this->assertSame(0, AdmissionFormField::count());
    }

    public function test_import_flow_over_api(): void
    {
        $branch = $this->branch();
        $file = UploadedFile::fake()->createWithContent('l.csv', "branch,first_name,phone,source\n{$branch->code},ريم,0507778889,phone\nXX,a,1,phone\n");

        $import = $this->post('/api/v1/settings/imports', ['entity' => 'leads', 'file' => $file], $this->admin() + ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.valid_rows', 1)
            ->assertJsonPath('data.rejected_rows', 1)
            ->assertJsonMissingPath('data.rows')
            ->json('data');

        $this->getJson('/api/v1/settings/imports/'.$import['id'], $this->admin())->assertOk()->assertJsonPath('data.status', 'preview');
        $this->postJson('/api/v1/settings/imports/'.$import['id'].'/commit', [], $this->admin())->assertOk()->assertJsonPath('data.imported_rows', 1);

        $rival = $this->rivalTenant(['M11', 'M02']);
        $this->getJson('/api/v1/settings/imports/'.$import['id'], $this->tokenFor($rival['user']))->assertNotFound();
        $this->assertSame(1, DataImport::count());
    }

    public function test_data_requests_and_integrations(): void
    {
        $lead = $this->freshOpportunity();
        $id = $this->postJson('/api/v1/settings/data-requests', ['type' => 'deletion', 'opportunity_id' => $lead->id, 'reason' => 'طلب الأسرة'], $this->admin())
            ->assertCreated()->assertJsonPath('data.impact.opportunities', 1)->json('data.id');

        $this->getJson('/api/v1/settings/data-requests', $this->admin())->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson("/api/v1/settings/data-requests/{$id}/review", ['action' => 'reject', 'review_note' => 'بيانات ناقصة'], $this->admin())
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame('rejected', DataRequest::find($id)->status);

        $rows = collect($this->getJson('/api/v1/settings/integrations', $this->admin())->assertOk()->json('data'))->keyBy('key');
        $this->assertSame('not_connected', $rows['school_sis']['status']);
        $this->assertSame('not_connected', $rows['payment']['status']);
        // الرمز المستخدم في هذا الطلب نفسه رمز نشط ⇒ واجهة الربط مفعّلة فعلاً.
        $this->assertSame('connected', $rows['api']['status']);
    }
}
