<?php

namespace Tests\Feature\M11;

use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\DataImport;
use App\Models\Opportunity;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Api\ApiTestCase;

/** M11 S10 — استيراد CSV: معاينة بأخطاء لكل صف، مطابقة أعمدة، اعتماد ضمن النطاق والصلاحية. */
class DataImportTest extends ApiTestCase
{
    private function csv(string $content, string $name = 'leads.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function otherBranch(): Branch
    {
        return Branch::where('organization_id', $this->primaryOrg()->id)->where('id', '!=', $this->branch()->id)->orderBy('id')->firstOrFail();
    }

    public function test_template_download_lists_expected_columns(): void
    {
        $this->actingAs($this->primaryAdmin())
            ->get(route('settings.import.template', 'leads'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertSee('branch,first_name,last_name');
        $this->get(route('settings.import.template', 'nope'))->assertNotFound();
    }

    public function test_leads_import_previews_errors_then_commits_only_valid_rows(): void
    {
        $admin = $this->primaryAdmin();
        $branch = $this->branch();
        $existing = $this->freshOpportunity(null, ['phone' => '0500000777', 'first_name' => 'مكرر']);
        $before = Opportunity::count();

        $content = "branch,first_name,phone,source,email,birth_date\n"
            ."{$branch->code},سارة,0501112223,whatsapp,sara@example.test,2019-05-01\n"   // صالح
            ."{$branch->code},سارة,0501112223,whatsapp,,\n"                              // مكرر داخل الملف
            ."NOPE,علي,0501112224,whatsapp,,\n"                                          // فرع غير معروف
            ."{$branch->code},نور,0501112225,pigeon,bad-email,2019-13-40\n"              // مصدر وبريد وتاريخ
            ."{$branch->code},مكرر,0500000777,phone,,\n";                                // فرصة قائمة

        $this->actingAs($admin)->post(route('settings.import.upload'), ['entity' => 'leads', 'file' => $this->csv($content)])
            ->assertRedirect()->assertSessionHasNoErrors();

        $import = DataImport::firstOrFail();
        $this->assertSame('preview', $import->status);
        $this->assertSame(5, $import->total_rows);
        $this->assertSame(1, $import->valid_rows);
        $this->assertSame(4, $import->rejected_rows);
        $this->assertSame($before, Opportunity::count(), 'المعاينة لا تكتب شيئاً');

        $errors = $import->row_errors;
        $this->assertStringContainsString('الصف 2', __('m11.import.errors.duplicate_in_file', ['row' => 2]));
        $this->assertStringContainsString('NOPE', implode(' ', $errors['2']));
        $this->assertCount(3, $errors['3']);
        $this->assertStringContainsString($existing->reference, implode(' ', $errors['4']));

        $this->get(route('settings.index', ['tab' => 'import', 'import' => $import->id]))
            ->assertOk()->assertSee(__('m11.import.errors_title'))->assertSee(__('m11.import.commit', ['n' => 1]));

        $report = $this->get(route('settings.import.errors', $import))->assertOk()->getContent();
        $this->assertStringContainsString('NOPE', $report);

        $this->post(route('settings.import.commit', $import))->assertRedirect()->assertSessionHas('sf_toast');
        $import->refresh();
        $this->assertSame('committed', $import->status);
        $this->assertSame(1, $import->imported_rows);
        $this->assertSame($before + 1, Opportunity::count());
        $lead = Opportunity::where('phone', '0501112223')->firstOrFail();
        $this->assertSame($branch->id, $lead->branch_id);
        $this->assertSame('2019-05-01', $lead->birth_date?->format('Y-m-d') ?? (string) $lead->birth_date);
        $this->assertTrue(AuditLog::where('action', 'settings.import_committed')->exists());
        $this->assertTrue(AuditLog::where('action', 'opportunity.created')->where('entity_id', (string) $lead->id)->exists());

        // لا اعتماد مرتين.
        $this->post(route('settings.import.commit', $import))->assertSessionHasErrors('import_form');
    }

    public function test_column_mapping_can_be_corrected_manually(): void
    {
        $branch = $this->branch();
        $content = "الفرع,الاسم,جوال,القناة\n{$branch->code},ليان,0502223334,phone\n";

        $this->actingAs($this->primaryAdmin())->post(route('settings.import.upload'), ['entity' => 'leads', 'file' => $this->csv($content)]);
        $import = DataImport::firstOrFail();
        $this->assertSame(0, $import->valid_rows); // first_name/phone/source غير مطابقة تلقائياً

        $this->patch(route('settings.import.mapping', $import), ['mapping' => ['branch' => 0, 'first_name' => 1, 'phone' => 2, 'source' => 3]])
            ->assertSessionHasNoErrors();
        $import->refresh();
        $this->assertTrue($import->mapping_confirmed);
        $this->assertSame(1, $import->valid_rows);

        $this->patch(route('settings.import.mapping', $import), ['mapping' => ['branch' => 0, 'first_name' => 0]])->assertSessionHasErrors('mapping');
        $this->patch(route('settings.import.mapping', $import), ['mapping' => ['branch' => 9]])->assertSessionHasErrors('mapping');
    }

    public function test_out_of_scope_branch_rows_are_rejected_for_scoped_user(): void
    {
        $user = $this->branchScopedUser([$this->branch()->id], ['m11.screen', 'm11.settings.manage', 'm02.screen', 'm02.record']);
        $other = $this->otherBranch();
        $content = "branch,first_name,phone,source\n{$other->code},خارج,0503334445,phone\n{$this->branch()->code},داخل,0503334446,phone\n";

        $this->actingAs($user)->post(route('settings.import.upload'), ['entity' => 'leads', 'file' => $this->csv($content)])->assertSessionHasNoErrors();
        $import = DataImport::firstOrFail();
        $this->assertSame(1, $import->valid_rows);
        $this->assertStringContainsString($other->name, implode(' ', $import->row_errors['0']));

        // فرع جديد يحتاج نطاق كل الفروع.
        $this->post(route('settings.import.upload'), ['entity' => 'branches', 'file' => $this->csv("name,code\nX,X1\n", 'b.csv')])->assertForbidden();
    }

    public function test_import_requires_target_module_record_permission(): void
    {
        $user = $this->branchScopedUser([$this->branch()->id], ['m11.screen', 'm11.settings.manage']);

        $this->actingAs($user)->post(route('settings.import.upload'), ['entity' => 'leads', 'file' => $this->csv("branch\nx\n")])->assertForbidden();
        $this->assertSame(0, DataImport::count());
    }

    public function test_file_validation_rejects_xlsx_empty_and_oversized_rowcount(): void
    {
        $this->actingAs($this->primaryAdmin());

        $this->post(route('settings.import.upload'), ['entity' => 'leads', 'file' => $this->csv('x', 'a.xlsx')])->assertSessionHasErrors('file');
        $this->post(route('settings.import.upload'), ['entity' => 'leads', 'file' => $this->csv("branch,first_name\n")])->assertSessionHasErrors('file');
        $this->post(route('settings.import.upload'), ['entity' => 'nope', 'file' => $this->csv("a\nb\n")])->assertSessionHasErrors('entity');
        $this->post(route('settings.import.upload'), ['entity' => 'leads', 'file' => $this->csv("a\n".str_repeat("x\n", 5001))])->assertSessionHasErrors('file');
        $this->assertSame(0, DataImport::count());
    }

    public function test_applications_and_branches_import(): void
    {
        $admin = $this->primaryAdmin();
        $lead = $this->freshOpportunity();
        $year = $this->year();

        $content = "lead_reference,academic_year,grade\n{$lead->reference},{$year->code},الأول الابتدائي\nL-2026-99999,{$year->code},\n";
        $this->actingAs($admin)->post(route('settings.import.upload'), ['entity' => 'applications', 'file' => $this->csv($content)]);
        $import = DataImport::latest('id')->firstOrFail();
        $this->assertSame(1, $import->valid_rows);
        $this->post(route('settings.import.commit', $import));
        $this->assertTrue(Application::where('opportunity_id', $lead->id)->where('academic_year_id', $year->id)->exists());

        // طلب ثانٍ لنفس الفرصة والعام يُرفض في المعاينة.
        $this->post(route('settings.import.upload'), ['entity' => 'applications', 'file' => $this->csv("lead_reference,academic_year\n{$lead->reference},{$year->code}\n")]);
        $this->assertSame(0, DataImport::latest('id')->first()->valid_rows);

        $this->post(route('settings.import.upload'), ['entity' => 'branches', 'file' => $this->csv("name,code\nفرع الشروق,shr1\nمكرر,{$this->branch()->code}\n", 'b.csv')]);
        $import = DataImport::latest('id')->firstOrFail();
        $this->assertSame(1, $import->valid_rows);
        $this->post(route('settings.import.commit', $import));
        $this->assertTrue(Branch::where('organization_id', $admin->organization_id)->where('code', 'SHR1')->exists());
    }

    public function test_discard_and_tenant_isolation(): void
    {
        $this->actingAs($this->primaryAdmin())->post(route('settings.import.upload'), ['entity' => 'leads', 'file' => $this->csv("branch,first_name,phone,source\n{$this->branch()->code},a,0501,phone\n")]);
        $import = DataImport::firstOrFail();

        $rival = $this->rivalTenant(['M11', 'M02']);
        $this->actingAs($rival['user'])->post(route('settings.import.commit', $import))->assertNotFound();
        $this->get(route('settings.import.errors', $import))->assertNotFound();

        $this->actingAs($this->primaryAdmin())->post(route('settings.import.discard', $import))->assertSessionHas('sf_toast');
        $this->assertSame('discarded', $import->fresh()->status);
        $this->post(route('settings.import.commit', $import))->assertSessionHasErrors('import_form');
    }
}
