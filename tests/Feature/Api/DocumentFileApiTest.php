<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\ApplicationService;
use Illuminate\Http\UploadedFile;
use App\Services\DocumentScanner;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeDocumentScanner;

/**
 * ملفات مستندات الطلب (P1.7).
 *
 * الفحص على قواعد لا على happy path:
 *
 *   1. لا يُقبل ملف لنوع مرفوض — ولا بامتداد يخدع ولا بمحتوى
 *      يخدع. الحاجزان مستقلان، وتخطّي أحدهما لا يمرّ.
 *   2. الملف المرفوع لا يُفتح أثناء الحجر.
 *   3. المستند لا يُقرأ أو يُكتب خارج طلبه، ولا عبر مستأجر آخر.
 *   4. المستند المعتمد لا يُلمس.
 *   5. الاستبدال لا يترك الملف السابق.
 *
 * القرص `local` مزيّف بـ Storage::fake في كل اختبار: لا ملف على
 * القرص الحقيقي حتى لو مرّت حالة خاطئة.
 */
class DocumentFileApiTest extends ApiTestCase
{
    /** @var array<int, string> */
    private const SCREEN = ['m04.screen'];

    /** @var array<int, string> */
    private const RECORD = ['m04.screen', 'm04.record', 'm04.document'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('schoolfinder.documents.disk', 'local'));

        // ماسح نظيف: اختبارات هذا الملف تفحص الرفع والحجر
        // والاستبدال، لا الماسح نفسه — له ملفُه. clamd غير موجود
        // في CI، فبلا هذا التصنيف كل رفعٍ يقع في `unavailable`
        // واختبارات التنزيل تسقط لسببٍ لا علاقة له بما تفحصه.
        $this->scanner = new FakeDocumentScanner;
        $this->app->instance(DocumentScanner::class, $this->scanner);

        // بلا حجر افتراضياً: أغلب الفحوص عنه، والحجر له اختباره
        // الخاص. الاختبار الذي يهمّه الحجر يضبطه صفراً بنفسه.
        config(['schoolfinder.documents.quarantine_minutes' => 0]);
    }

    private FakeDocumentScanner $scanner;

    /* ------------------------------------------------------------------ */
    /* الرفع */
    /* ------------------------------------------------------------------ */

    public function test_a_pdf_can_be_uploaded_and_is_recorded_with_its_facts(): void
    {
        [$application, $document] = $this->document();

        $response = $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile('report.pdf', 120)],
            $this->tokenFor($this->uploader()),
        );

        $response->assertCreated()
            ->assertJsonPath('data.key', $document->key)
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.file.has_file', true)
            ->assertJsonPath('data.file.mime_type', 'application/pdf')
            ->assertJsonPath('data.file.original_name', 'report.pdf')
            ->assertJsonPath('data.file.quarantined', false);

        $fresh = $document->refresh();

        $this->assertSame('submitted', $fresh->status, 'الرفع لا يضبط الحالة');
        $this->assertNotNull($fresh->submitted_at);
        $this->assertNotNull($fresh->checksum);
        $this->assertSame(64, strlen((string) $fresh->checksum), 'البصمة ليست SHA-256.');
        $this->assertTrue(Storage::disk($fresh->disk)->exists($fresh->path), 'الملف ليس على القرص.');
    }

    /**
     * الامتداد على القرص من البيضاء، لا من اسم الملف المُرسل.
     *
     * ملف اسمه `x.php` بمحتوى PDF مرفوض أصلاً؛ واسم خبيث
     * بامتداد مقبول يخرج بامتداد حقيقي على القرص. الاسم الأصلي
     * يُحفظ للعرض ولا يدخل المسار.
     */
    public function test_the_stored_extension_comes_from_the_allowlist_never_the_filename(): void
    {
        [$application, $document] = $this->document();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => UploadedFile::fake()->create('evil.php', 20, 'application/pdf')],
            $this->tokenFor($this->uploader()),
        )->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_FILE_TYPE);

        [$application, $document] = $this->document();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile('my report.pdf', 20)],
            $this->tokenFor($this->uploader()),
        )->assertCreated();

        $path = $document->refresh()->path;

        $this->assertStringEndsWith('.pdf', $path);
        $this->assertStringNotContainsString('my report', $path, 'اسم الملف المُرسل تسرّب إلى المسار');
        $this->assertStringNotContainsString(' ', $path);
    }

    /**
     * الامتداد مقبول لكن المحتوى ملف تنفيذي: الطبقة الثانية هي
     * التي تصده. اسم `.pdf` لا يجعله PDF.
     */
    public function test_a_lying_extension_is_caught_by_the_content_check(): void
    {
        [$application, $document] = $this->document();

        $this->post(
            $this->fileUrl($application, $document),
            // امتداد pdf مقبول، والمحتوى نص تنفيذي.
            ['file' => UploadedFile::fake()->createWithContent('payload.pdf', "<?php echo 'x';")],
            $this->tokenFor($this->uploader()),
        )->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_FILE_TYPE);

        $this->assertNull($document->refresh()->path, 'الصفّ سجّل ملفاً مرفوضاً');

        // والمرفوض لا يبقى على القرص منسياً بلا مرجع.
        $this->assertSame([], Storage::disk($this->disk())->allFiles(), 'ملف مرفوض بقي على القرص');
    }

    public function test_an_oversized_file_is_refused(): void
    {
        config(['schoolfinder.documents.max_kb' => 10]);

        [$application, $document] = $this->document();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => UploadedFile::fake()->create('big.pdf', 50, 'application/pdf')],
            $this->tokenFor($this->uploader()),
        )->assertStatus(422);

        $this->assertNull($document->refresh()->path);
    }

        /**
     * غائب الملف 422 لا 500.
     *
     * الكود `invalid_field` لا `required`: خريطة تحويل رسائل Laravel
     * في `ErrorCode::RULE_PREFIX_MAP` تُسقط كل ما يبدأ بـ«The » على
     * `invalid_field`، فلا يُميَّز الغائب عن الخاطئ إلا بنصّ الرسالة
     * المعروض. فجأة الكود مفيد في كل مكان إلا هنا، وهو نقصٌ في
     * الخريطة لا في هذا المسار.
     */
    public function test_a_missing_file_is_a_validation_error(): void
    {
        [$application, $document] = $this->document();

        $this->postJson($this->fileUrl($application, $document), [], $this->tokenFor($this->uploader()))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'file')
            ->assertJsonPath('errors.0.code', ErrorCode::INVALID_FIELD);
    }

    /* ------------------------------------------------------------------ */
    /* الحجر */
    /* ------------------------------------------------------------------ */

    public function test_a_freshly_uploaded_file_is_quarantined_and_not_downloadable(): void
    {
        config(['schoolfinder.documents.quarantine_minutes' => 60]);

        [$application, $document] = $this->document();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile('fresh.pdf')],
            $this->tokenFor($this->uploader()),
        )->assertCreated()
            ->assertJsonPath('data.file.quarantined', true);

        $this->getJson($this->fileUrl($application, $document), $this->tokenFor($this->uploader()))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::FILE_QUARANTINED)
            ->assertJsonPath('meta.reason', ErrorCode::FILE_QUARANTINED)
            ->assertJsonStructure(['meta' => ['quarantined_until']]);
    }

    public function test_the_quarantine_expires_and_the_url_then_works(): void
    {
        config(['schoolfinder.documents.quarantine_minutes' => 60]);

        [$application, $document] = $this->document();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile('later.pdf')],
            $this->tokenFor($this->uploader()),
        )->assertCreated();

        $document->forceFill(['quarantined_until' => now()->subMinute()])->save();

        $this->getJson($this->fileUrl($application, $document), $this->tokenFor($this->uploader()))
            ->assertOk()
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonStructure(['data' => ['url', 'expires_in', 'original_name', 'mime_type']]);
    }

    public function test_a_document_without_a_file_has_no_url(): void
    {
        [$application, $document] = $this->document();

        $this->getJson($this->fileUrl($application, $document), $this->tokenFor($this->uploader()))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::MISSING_FILE);
    }

    public function test_a_row_pointing_at_a_missing_file_is_reported_as_an_inventory_fault(): void
    {
        [$application, $document] = $this->document();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile('gone.pdf')],
            $this->tokenFor($this->uploader()),
        )->assertCreated();

        // الملف يختفي من القرص بينما الصف ما زال يقول إنه موجود.
        Storage::disk($this->disk())->delete($document->refresh()->path);

        $this->getJson($this->fileUrl($application, $document), $this->tokenFor($this->uploader()))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::FILE_MISSING_ON_DISK);
    }

    /* ------------------------------------------------------------------ */
    /* الاستبدال والحذف */
    /* ------------------------------------------------------------------ */

    public function test_reuploading_replaces_the_previous_file(): void
    {
        [$application, $document] = $this->document();
        $headers = $this->tokenFor($this->uploader());

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile('first.pdf')],
            $headers,
        )->assertCreated();

        $firstPath = $document->refresh()->path;

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile('second.pdf', 20)],
            $headers,
        )->assertCreated();

        $second = $document->refresh();

        $this->assertNotSame($firstPath, $second->path, 'الملف الجديد لم يفسّر المسار');
        $this->assertFalse(
            Storage::disk($second->disk)->exists($firstPath),
            'الملف السابق بقي: الرفع تراكم لا استبدال.',
        );
        $this->assertSame('second.pdf', $second->original_name);
    }

    public function test_deleting_the_file_keeps_the_row_and_resets_its_state(): void
    {
        [$application, $document] = $this->document();
        $headers = $this->tokenFor($this->uploader());

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile('temp.pdf')],
            $headers,
        )->assertCreated();

        $path = $document->refresh()->path;

        $this->deleteJson($this->fileUrl($application, $document), [], $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'missing')
            ->assertJsonPath('data.file.has_file', false)
            ->assertJsonPath('data.file.checksum', null);

        $this->assertFalse(Storage::disk($this->disk())->exists($path), 'الملف لم يُحذف من القرص');
        $this->assertNotNull(
            ApplicationDocument::find($document->id),
            'حذف الملف حذف الصفّ، فتضيع حالة المراجعة.',
        );
    }

    /* ------------------------------------------------------------------ */
    /* القواعد */
    /* ------------------------------------------------------------------ */

    public function test_an_approved_document_accepts_no_file_writes(): void
    {
        [$application, $document] = $this->document();
        $headers = $this->tokenFor($this->uploader());

        $document->forceFill(['status' => 'approved', 'approved_at' => now()])->save();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => $this->pdfFile('late.pdf')],
            $headers,
        )->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::FILE_LOCKED);

        $this->deleteJson($this->fileUrl($application, $document), [], $headers)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', ErrorCode::FILE_LOCKED);
    }

    public function test_writing_a_file_requires_the_document_permission_level(): void
    {
        [$application, $document] = $this->document();

        // شاشة فقط: يرى القائمة ويقرأ الحالة، ولا يرفع.
        $this->post(
            $this->fileUrl($application, $document),
            ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
            $this->tokenFor($this->userWith(self::SCREEN)),
        )->assertStatus(403)
            ->assertJsonPath('meta.required_permission', 'm04.document');
    }

    public function test_a_document_of_another_tenant_is_404_not_403(): void
    {
        $rival = $this->rivalTenant();

        // المستأجر المنافس يُبنى بفرصته فقط، فنصنع له طلباً هنا.
        // الغرض اختبار العزل، لا إعادة بناء بذور المستأجر كاملاً.
        $theirApplication = Application::create([
            'organization_id' => $rival['org']->id,
            'opportunity_id' => $rival['opportunity']->id,
            'academic_year_id' => $rival['year']->id,
            'branch_id' => $rival['branch']->id,
            'status' => 'draft',
            'grade' => 'Rival Grade',
            'first_name' => 'Rival',
            'last_name' => 'Applicant',
            'phone' => '0508887777',
        ]);

        app(ApplicationService::class)->syncDocuments($theirApplication);

        $theirDocument = $theirApplication->documents()->firstOrFail();

        $this->getJson(
            $this->fileUrl($theirApplication, $theirDocument),
            $this->tokenFor($this->uploader()),
        )->assertStatus(404)
            ->assertJsonPath('errors.0.code', ErrorCode::NOT_FOUND);

        $this->post(
            $this->fileUrl($theirApplication, $theirDocument),
            ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
            $this->tokenFor($this->uploader()),
        )->assertStatus(404);
    }

    public function test_a_document_of_another_application_is_404(): void
    {
        [$application, $document] = $this->document();

        $other = Application::where('organization_id', $application->organization_id)
            ->whereKeyNot($application->id)
            ->firstOrFail();

        $this->getJson(
            $this->fileUrl($other, $document),
            $this->tokenFor($this->uploader()),
        )->assertStatus(404);
    }

    public function test_guests_are_rejected(): void
    {
        [$application, $document] = $this->document();

        $this->post(
            $this->fileUrl($application, $document),
            ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
        )->assertStatus(401);
    }

    /* ------------------------------------------------------------------ */
    /* أرضية */
    /* ------------------------------------------------------------------ */

    /**
     * ملف PDF بمحتوى حقيقي وحجم معطى.
     *
     * `UploadedFile::fake()->create()` يملأ الملف بأصفار، و
     * `mime_content_type()` على ملف أصفار يعطي `application/octet-stream`
     * فيرفضه الفحص الحقيقي. رفضٌ صحيح وخطأ في العيّنة: الملف الوهمي
     * ليس PDF ولا شيء. لذا نبني المحتوى من البايتات السحرية.
     */
    private function pdfFile(string $name = 'doc.pdf', int $kilobytes = 1): UploadedFile
    {
        $body = "%PDF-1.4\n".str_repeat("% padding line to reach the requested size\n", max(1, $kilobytes * 24));

        return UploadedFile::fake()->createWithContent($name, $body);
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
            'grade' => 'grade-for-file',
            'first_name' => 'File',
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
            'grade' => 'grade-for-file',
            'first_name' => 'File',
            'last_name' => 'Target',
            'phone' => '05'.random_int(10000000, 99999999),
        ]);

        // المستندات تُزرع من الإعدادات عبر الخدمة، لا بإنشاء مباشر:
        // الاختبار الذي يبني صفاً بنفسه يفحص بناء صفٍّ لا بناء
        // التطبيق.
        app(ApplicationService::class)->syncDocuments($application);

        $document = $application->documents()->firstOrFail();

        return [$application, $document];
    }

    private function fileUrl(Application $application, ApplicationDocument $document): string
    {
        return "/api/v1/applications/{$application->id}/documents/{$document->id}/file";
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function userWith(array $keys): User
    {
        $org = $this->primaryOrg();
        $branch = Branch::where('organization_id', $org->id)->orderBy('id')->firstOrFail();

        // بريد فريد دائماً: بريد مشتقّ من المفاتيح وحدها يتكرر
        // عند استدعاء المساعد مرتين في الاختبار نفسه، فيسقط
        // الاختبار بقيد التفرّد لا بما يفحصه.
        $user = User::create([
            'name' => 'Scoped Uploader',
            'email' => 'scoped-'.substr(md5($org->id.implode(',', $keys).microtime(true).random_int(1, 1_000_000)), 0, 10).'@example.test',
            'password' => 'password',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $role = \App\Models\Role::create([
            'organization_id' => $org->id,
            'name' => 'Scoped Uploader Role',
            'key' => 'scoped-uploader-'.$user->id,
            'is_system' => false,
        ]);

        $role->permissions()->attach(
            \App\Models\Permission::whereIn('key', $keys)->pluck('id'),
        );

        \App\Models\RoleUser::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'branch_scope' => [(string) $branch->id],
        ]);

        return $user;
    }

    private function uploader(): User
    {
        return $this->userWith(self::RECORD);
    }

    private function disk(): string
    {
        return (string) config('schoolfinder.documents.disk', 'local');
    }
}
