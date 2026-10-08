<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Models\ApplicationDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ملفات مستندات الطلب (P1.7).
 *
 * قواعد لا تُخالَف، لكلٍّ منها سبب:
 *
 *  1. لا مسار ثابت. المسار عشوائي (`documents/{org}/{id}/{32hex}`)،
 *     فلا يُستنتج من `application_id + key` وإن عُرفت أرقامهما.
 *  2. الامتداد من بيضاء الإعداد، لا من اسم الملف ولا من ترويسة
 *     `Content-Type` — وكلاهما يكتبه المرسل.
 *  3. المحتوى هو الحَكَم. الامتداد طبقة أولى تُرفض قبل قراءة
 *     الملف، والفحص الحقيقي بعده هو الذي يقرّر.
 *  4. الرفع يستبدل، والاستبدال يحذف. نسخ متراكمة تحت مفتاح واحد
 *     تجعل "تعديل المستند" تراجعاً بلا أثر.
 *  5. الحجر افتراضي. `quarantined_until` يُضبط عند الرفع، والتنزيل
 *     يُرفض ما دام في المستقبل.
 */
class DocumentFileService
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DocumentScanner $scanner,
    ) {}

    /**
     * رفع ملف إلى مستند.
     */
    public function store(User $actor, ApplicationDocument $document, UploadedFile $file): ApplicationDocument
    {
        $this->assertMutable($document);
        $this->assertExtension($file);

        $disk = $this->disk();
        $directory = $this->directoryFor($document);

        // يُكتب بلا امتداد أولاً: الامتداد يُشتقّ من نوع المحتوى
        // المكتشوف، وهو لا يُعرف قبل قراءة الملف. التسمية بالتخمين
        // ثم الفحص تترك على القرص اسماً ممّا يكذب.
        $staged = Str::random(32);
        $file->storeAs($directory, $staged, ['disk' => $disk]);

        try {
            $mime = $this->assertDetectedMime($disk, $directory, $staged);
        } catch (ApiException $e) {
            // ملف مرفوض لا يبقى على القرص: «منسي» ليس «مرفوضاً»،
            // والمرفوض بلا مرجع لا يستطيع أحد إنهاءه.
            $this->deleteQuietly($disk, "{$directory}/{$staged}");

            throw $e;
        }

        $extension = config('schoolfinder.documents.mimes.'.$mime);
        $final = $staged.'.'.$extension;
        $this->move($disk, "{$directory}/{$staged}", "{$directory}/{$final}");

        // الحذف بعد النجاح: استبدال ملف بنسخة جيدة لا يجوز أن
        // يُفقد القديم إن ضاع الجديد.
        $this->purgePrevious($document);

        $document->forceFill(array_merge(
            $this->fileAttributes($actor, $disk, "{$directory}/{$final}", $mime, $file),
            $this->scan($document, $disk, "{$directory}/{$final}"),
            ['status' => 'submitted', 'submitted_at' => now(), 'rejection_reason' => null, 'reviewed_by' => null, 'reviewed_at' => null],
        ))->save();

        // M04 (ص 17): كل رفع إصدار جديد قيد المراجعة، ويُغلق طلب الاستكمال المفتوح على المستند.
        \App\Models\ApplicationDocumentVersion::recordUpload($document, $actor->id);
        \App\Models\ApplicationCompletionRequest::where('application_document_id', $document->id)
            ->whereNull('fulfilled_at')->update(['fulfilled_at' => now()]);

        $this->audit->log(
            'document.file_stored',
            'M04',
            $document->getMorphClass(),
            $document->getKey(),
            null,
            [
                'key' => $document->key,
                'size_bytes' => $document->size_bytes,
                'mime_type' => $document->mime_type,
                'checksum' => $document->checksum,
            ],
            $actor->id,
            $actor->organization_id,
        );

        return $document;
    }

    /**
     * حذف ملف مستند. الصفّ يبقى بحالة `missing`.
     *
     * حذف الصفّ يحذف سجل المراجعة والتدقيق معه، وهما أثمن من
     * الملف. الملف وحده هو القابل للحذف.
     */
    public function destroy(User $actor, ApplicationDocument $document): void
    {
        $this->assertMutable($document);

        $this->purgePrevious($document);

        $document->forceFill([
            'disk' => null,
            'path' => null,
            'original_name' => null,
            'mime_type' => null,
            'size_bytes' => null,
            'checksum' => null,
            'uploaded_by' => null,
            'uploaded_at' => null,
            'quarantined_until' => null,
            'scan_result' => null,
            'scan_engine' => null,
            'scan_detail' => null,
            'scanned_at' => null,
            'status' => 'missing',
        ])->save();

        $this->audit->log(
            'document.file_destroyed',
            'M04',
            $document->getMorphClass(),
            $document->getKey(),
            null,
            ['key' => $document->key],
            $actor->id,
            $actor->organization_id,
        );
    }

    /**
     * رابط تنزيل موقّع، أو رفض بالسبب.
     */
    public function signedUrl(User $actor, ApplicationDocument $document): string
    {
        if (! $document->hasFile()) {
            throw ApiException::field(ErrorCode::MISSING_FILE, 'file');
        }

        // ملف في الحجر لا يُفتح: الرفع متاح للقراءة أما الفحص
        // فليس. الرفض هنا أوضح من رابط يفشل عند أول click.
        if (! $document->isCleared()) {
            throw ApiException::fieldWithMeta(
                ErrorCode::FILE_QUARANTINED,
                'file',
                [
                    'reason' => ErrorCode::FILE_QUARANTINED,
                    'quarantined_until' => $document->quarantined_until?->toIso8601String(),
                    'scan_result' => $document->scan_result,
                ],
            );
        }

        // الملف على القرص أولاً: إن لم يكن موجوداً فكلام «لم يُفحص»
        // لا معنى له، والعطل هنا في المخزون لا في الفحص. الترتيب
        // مقصود — إ.reverse يجعله طلباً عن فحصٍ لملفٍ غير موجود.
        if (! Storage::disk($document->disk)->exists($document->path)) {
            // الصف يقول إن هناك ملفاً والقرص لا يقول: تناقض
            // مخزون، وهو أسوأ من «لا ملف» لأنه يوهم بأن الملف
        // مقصود — عكسُه يجعله طلباً عن فحصٍ لملفٍ غير موجود.
            throw ApiException::fieldWithMeta(
                ErrorCode::FILE_MISSING_ON_DISK,
                'file',
                ['reason' => ErrorCode::FILE_MISSING_ON_DISK],
            );
        }

        // ثم الفحص: `clean` وحدها تفتح. من لم يُفحص يبقى محبوساً
        // إلى حين يُفحص، فتعطّل الأداة لا يفتح الأبواب.
        if ($document->scan_result !== DocumentScanResult::CLEAN) {
            throw ApiException::fieldWithMeta(
                ErrorCode::FILE_NOT_SCANNED,
                'file',
                [
                    'reason' => ErrorCode::FILE_NOT_SCANNED,
                    'scan_result' => $document->scan_result,
                ],
            );
        }

        return Storage::disk($document->disk)->temporaryUrl(
            $document->path,
            now()->addMinutes((int) config('schoolfinder.documents.signed_url_minutes', 10)),
        );
    }

    /**
     * يفحص الملف المرفوع ويقرّر مدة الحجر.
     *
     * القرص والمسار يُمرَّران صراحةً لا يُقرآن من `$document`: الحفظ
     * لم يقع بعد، فالقراءة من النموذج تُرجع `null` ويحذف الحذفُ
     * لا شيئاً. برمجيّة مكتشَفة **تُحذف** فوراً وتُرفض — لا محبس
     * بمهلة.
     *
     * @param  string  $disk  قرص التخزين.
     * @param  string  $path  المسار على القرص.
     * @return array<string, mixed>
     */
    private function scan(ApplicationDocument $document, string $disk, string $path): array
    {
        $result = $this->scanner->scan($document, $disk, $path);

        if ($result->isInfected()) {
            $this->deleteQuietly($disk, $path);

            $this->audit->log(
                'document.file_rejected_infected',
                'M04',
                $document->getMorphClass(),
                $document->getKey(),
                null,
                ['key' => $document->key, 'engine' => $result->engine],
                null,
                $document->organization_id,
            );

            throw ApiException::fieldWithMeta(
                ErrorCode::FILE_INFECTED,
                'file',
                ['reason' => ErrorCode::FILE_INFECTED, 'engine' => $result->engine],
            );
        }

        $minutes = (int) config('schoolfinder.documents.quarantine_minutes', 60);

        return [
            'scan_result' => $result->verdict,
            'scan_engine' => $result->engine,
            'scan_detail' => $result->detail,
            'scanned_at' => $result->isUnavailable() ? null : now(),
            'quarantined_until' => $minutes > 0 ? now()->addMinutes($minutes) : null,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* داخلي */
    /* ------------------------------------------------------------------ */

    /**
     * المستند في حالة تقبل الكتابة.
     *
     * المعتمد لا يُلمس. تعديل مستند معتمد يفتح باب إعادة كتابة
     * قاعدة القبول، وأخطر أن يرفعه من رفعه.
     */
    private function assertMutable(ApplicationDocument $document): void
    {
        if ($document->status === 'approved') {
            throw ApiException::field(ErrorCode::FILE_LOCKED, 'status');
        }
    }

    /**
     * الامتداد المسموح، قبل قراءة الملف.
     */
    private function assertExtension(UploadedFile $file): void
    {
        $allowed = (array) config('schoolfinder.documents.extensions', []);
        $extension = strtolower($file->getClientOriginalExtension());

        if ($extension === '' || ! in_array($extension, $allowed, true)) {
            throw ApiException::field(ErrorCode::INVALID_FILE_TYPE, 'file');
        }
    }

    /**
     * نوع المحتوى المكتشَف، مرفوضاً ما خرج عن البيضاء.
     */
    private function assertDetectedMime(string $disk, string $directory, string $staged): string
    {
        $absolute = Storage::disk($disk)->path("{$directory}/{$staged}");

        $detected = is_file($absolute) ? (mime_content_type($absolute) ?: null) : null;
        $allowed = (array) config('schoolfinder.documents.mimes', []);

        if ($detected === null || ! isset($allowed[$detected])) {
            throw ApiException::field(ErrorCode::INVALID_FILE_TYPE, 'file');
        }

        return $detected;
    }

    private function move(string $disk, string $from, string $to): void
    {
        if (! Storage::disk($disk)->move($from, $to)) {
            $this->deleteQuietly($disk, $from);

            throw ApiException::field(ErrorCode::INVALID_FILE_TYPE, 'file');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function fileAttributes(User $actor, string $disk, string $path, string $mime, UploadedFile $file): array
    {
        $absolute = Storage::disk($disk)->path($path);
        $quarantine = (int) config('schoolfinder.documents.quarantine_minutes', 60);

        return [
            'disk' => $disk,
            'path' => $path,
            // الاسم الأصلي للعرض في السجلّ، ولا يدخل المسار أبداً.
            'original_name' => Str::limit((string) $file->getClientOriginalName(), 255, ''),
            'mime_type' => $mime,
            'size_bytes' => is_file($absolute) ? (int) filesize($absolute) : (int) $file->getSize(),
            'checksum' => is_file($absolute) ? hash_file('sha256', $absolute) : null,
            'uploaded_by' => $actor->id,
            'uploaded_at' => now(),
            'quarantined_until' => $quarantine > 0 ? now()->addMinutes($quarantine) : null,
        ];
    }

    private function directoryFor(ApplicationDocument $document): string
    {
        return sprintf('documents/%d/%d', $document->organization_id, $document->id);
    }

    /**
     * حذف الملف المسجَّل سابقاً، إن وُجد.
     */
    private function purgePrevious(ApplicationDocument $document): void
    {
        if ($document->hasFile()) {
            $this->deleteQuietly($document->disk, $document->path);
        }
    }

    private function deleteQuietly(string $disk, ?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        try {
            Storage::disk($disk)->delete($path);
        } catch (\Throwable) {
            // الفشل في الحذف لا يُوقف العملية: الصفّ يُصفَّر والملف
            // اليتيم يُنتقى. عكسُه — رفع يفشل بسبب ملف قديم لا
            // يُحذف — يُخسر ملفاً جديداً كاملاً بلا سبب.
        }
    }

    private function disk(): string
    {
        return (string) config('schoolfinder.documents.disk', 'local');
    }
}
