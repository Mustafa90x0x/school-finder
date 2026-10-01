<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Opportunity;
use App\Services\DocumentScanResult;
use App\Services\DocumentScanner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeDocumentScanner;

/**
 * بوابة الفحص على ملفات المستندات.
 *
 * هذه هي الفجوة التي كان الحجر الزمني يسدّها بلا جوهر:
 * لا شيء كان يفحص البايتات. الاختبارات هنا تثبت القاعدة الثلاثة
 * التي بُنيت لأجلها:
 *
 *   1. `infected` — الملف **يُحذف** ويُرفَض الرفع. ليس محبوساً
 *      بمهلة: برمجية مكتشَفة لا تنتظر.
 *   2. `unavailable` — **ليست** `clean`. الملف يبقى محبوساً حتى
 *      بعد انتهاء الحجر. تعطّل الأداة بابُ تجاوزٍ إن عوملت
 *      كـ`clean`، وهذا هو الفحص.
 *   3. `clean` وحدها تفتح، وبعد انتهاء الحجر.
 *
 * القاعدة الثانية هي الأهم: الفحص الوحيد الذي يمنع تعطّل خدمة من
 * أن يصبح سياسة «افتح كل شيء».
 */
class DocumentScanApiTest extends ApiTestCase
{
    private FakeDocumentScanner $scanner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('schoolfinder.documents.disk', 'local'));

        $this->scanner = new FakeDocumentScanner;
        $this->app->instance(DocumentScanner::class, $this->scanner);

        // بلا حجر: كل الفحوص هنا على حكم الفحص نفسه. الحجر له
        // اختباره في DocumentFileApiTest.
        config(['schoolfinder.documents.quarantine_minutes' => 0]);
    }

    /* ------------------------------------------------------------------ */

    public function test_a_clean_scan_is_recorded_and_opens_the_file(): void
    {
        [$application, $document] = $this->document();

        $this->scanner->verdictAs(DocumentScanResult::CLEAN);

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile()],
            $this->headers(),
        )->assertCreated()
            ->assertJsonPath('data.file.scan_result', DocumentScanResult::CLEAN)
            ->assertJsonPath('data.file.is_readable', true);

        $this->getJson($this->fileUrl($application, $document), $this->headers())
            ->assertOk()
            ->assertJsonStructure(['data' => ['url']]);
    }

    public function test_an_infected_file_is_deleted_and_the_upload_refused(): void
    {
        [$application, $document] = $this->document();

        $this->scanner->verdictAs(DocumentScanResult::INFECTED);

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile()],
            $this->headers(),
        )->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::FILE_INFECTED);

        $fresh = $document->refresh();

        // لا مسار، ولا اسم، ولا حالة «مُرفع»: الرفع لم يحدث.
        $this->assertNull($fresh->path, 'ملف مصاب سُجّل على الصفّ.');
        $this->assertNull($fresh->original_name);
        $this->assertSame('missing', $fresh->status);
        $this->assertSame([], Storage::disk($this->disk())->allFiles(), 'ملف مصاب بقي على القرص.');
    }

    /**
     * جوهر الفحص: أداة غائبة ليست `clean`.
     *
     * مع `quarantine_minutes = 0` لا وجود لأي حجر زمني، فالباب
     * المتبقي هو حكم الفحص وحده. لو عوملت `unavailable` كـ`clean`
     * لأصبح تعطّل clamd — وهو الأسهل تشغيلاً من أي اختراق — وسيلة
     * لفتح كل ملف رفعه أي موظف.
     */
    public function test_an_unavailable_scanner_does_not_open_the_file(): void
    {
        [$application, $document] = $this->document();

        $this->scanner->verdictAs(DocumentScanResult::UNAVAILABLE);

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile()],
            $this->headers(),
        )->assertCreated()
            ->assertJsonPath('data.file.scan_result', DocumentScanResult::UNAVAILABLE)
            ->assertJsonPath('data.file.is_readable', false);

        $this->getJson($this->fileUrl($application, $document), $this->headers())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::FILE_NOT_SCANNED)
            ->assertJsonPath('meta.scan_result', DocumentScanResult::UNAVAILABLE);
    }

    /**
     * الملف موجود ومُرفع، والحكم غائب تماماً (صفّ من استيراد قديم):
     * يُرفض التنزيل. الافتراض مُغلق.
     */
    public function test_a_row_with_no_scan_verdict_is_refused(): void
    {
        [$application, $document] = $this->document();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile()],
            $this->headers(),
        )->assertCreated();

        // استعلام مباشر لا `forceFill()->save()`: صفة لم تُحمَّل أصلاً
        // ثم تُصفَّر بـnull لا يرى Eloquent فرقاً بين المعدوم
        // والمفقود فلا يُصدر UPDATE. هذا يحاكي صفاً قديماً بلا حكم.
        ApplicationDocument::whereKey($document->id)->update([
            'scan_result' => null,
            'scan_engine' => null,
            'scanned_at' => null,
        ]);

        $this->assertNull(
            ApplicationDocument::whereKey($document->id)->value('scan_result'),
            'لم يُصفَر scan_result في القاعدة.',
        );

        $this->getJson($this->fileUrl($application, $document), $this->headers())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::FILE_NOT_SCANNED);
    }

    public function test_the_verdict_survives_the_round_trip_and_reaches_the_audit(): void
    {
        [$application, $document] = $this->document();

        $this->scanner->verdictAs(DocumentScanResult::CLEAN);

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile()],
            $this->headers(),
        )->assertCreated();

        $fresh = $document->refresh();

        $this->assertSame(DocumentScanResult::CLEAN, $fresh->scan_result);
        $this->assertSame('fake', $fresh->scan_engine);
        $this->assertNotNull($fresh->scanned_at, 'وقت الفحص غير مسجَّل.');

        // `audit_logs` تحمل `entity_type`/`entity_id` كنصّ، لا
        // `subject_*` كمعرّف صنف. والفرق مقصود: النصّ يُقرأ بعد
        // إعادة تسمية الصنف، والمعرّف لا يُقرأ أصلاً.
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'document.file_stored',
            'entity_type' => $fresh->getMorphClass(),
            'entity_id' => (string) $fresh->id,
        ]);
    }

    public function test_an_infected_upload_is_audited_even_though_it_was_refused(): void
    {
        [$application, $document] = $this->document();

        $this->scanner->verdictAs(DocumentScanResult::INFECTED);

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile()],
            $this->headers(),
        )->assertStatus(422);

        // الرفض ليس بدايةً صامتة: محاولة رفع ملف مصاب سطر تدقيق،
        // وإلا كان الرفض بلا أثر والبحث عن مُرفَض لا يجد شيئاً.
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'document.file_rejected_infected',
            'entity_type' => $document->getMorphClass(),
            'entity_id' => (string) $document->id,
        ]);
    }

    public function test_deleting_the_file_clears_the_verdict_with_it(): void
    {
        [$application, $document] = $this->document();
        $headers = $this->headers();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile()],
            $headers,
        )->assertCreated();

        $this->deleteJson($this->fileUrl($application, $document), [], $headers)
            ->assertOk()
            ->assertJsonPath('data.file.scan_result', null)
            ->assertJsonPath('data.file.is_readable', false);

        $this->assertNull($document->refresh()->scanned_at);
    }

    /* ------------------------------------------------------------------ */

    private function headers(): array
    {
        // المدير الفائق: كل الصلاحيات، فلا يفشل الاختبار على
        // `m04.document` ولا على النطاق. البوابة التي تُفحص هنا
        // بوابة الفحص لا بوابة الصلاحية.
        return $this->admin();
    }

    /**
     * @return array{0: Application, 1: ApplicationDocument}
     */
    private function document(): array
    {
        $year = $this->year();
        $branch = $this->branch();

        $opportunity = Opportunity::create([
            'organization_id' => $branch->organization_id,
            'branch_id' => $branch->id,
            'academic_year_id' => $year->id,
            'status' => 'new',
            'grade' => 'grade-for-scan',
            'first_name' => 'Scan',
            'last_name' => 'Target',
            'phone' => '05'.random_int(10000000, 99999999),
            'source' => 'form',
        ]);

        $application = Application::create([
            'organization_id' => $opportunity->organization_id,
            'opportunity_id' => $opportunity->id,
            'academic_year_id' => $year->id,
            'branch_id' => $branch->id,
            'status' => 'draft',
            'grade' => 'grade-for-scan',
            'first_name' => 'Scan',
            'last_name' => 'Target',
            'phone' => '05'.random_int(10000000, 99999999),
        ]);

        app(\App\Services\ApplicationService::class)->syncDocuments($application);

        return [$application, $application->documents()->firstOrFail()];
    }

    private function pdfFile(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'scan-target.pdf',
            "%PDF-1.4\n".str_repeat("% padded line\n", 20),
        );
    }

    private function fileUrl(Application $application, ApplicationDocument $document): string
    {
        return "/api/v1/applications/{$application->id}/documents/{$document->id}/file";
    }

    private function disk(): string
    {
        return (string) config('schoolfinder.documents.disk', 'local');
    }
}
