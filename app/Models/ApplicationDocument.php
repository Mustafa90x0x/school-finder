<?php

namespace App\Models;

use App\Services\DocumentScanResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * مستند طلب — صفّ قائمة تدقيق، و الحالة الآن تحمل ملفاً اختيارياً.
 *
 * الفصل مقصود: وجود الصفّ لا يعني وجود ملف، ووجود الملف لا يعني
 * قبوله. `status` تصف دورة المراجعة (missing → submitted →
 * approved) بينما الأعمدة الجديدة تصف الرفع. دمجهما يجعل حالة
 * واحدة تحكم أمرين مختلفين: أدوار القبول تقرأ `status` دون أن
 * تدري إن كان هناك ما يفتحونه أصلاً.
 */
class ApplicationDocument extends Model
{
    protected $table = 'application_documents';

    protected $fillable = [
        'organization_id',
        'application_id',
        'key',
        'name',
        'required',
        'status',
        'submitted_at',
        'approved_at',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'checksum',
        'uploaded_by',
        'uploaded_at',
        'quarantined_until',
        'scan_result',
        'scan_engine',
        'scan_detail',
        'scanned_at',
        // M04 S03 T2: «رفض مع سبب».
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'uploaded_at' => 'datetime',
            'quarantined_until' => 'datetime',
            'scanned_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'size_bytes' => 'integer',
            'uploaded_by' => 'integer',
        ];
    }

    /** الموديول المالك: M04. */
    public function moduleCode(): string
    {
        return 'M04';
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** إصدارات الملف (الأحدث أولاً). */
    public function versions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ApplicationDocumentVersion::class)->orderByDesc('version');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * هل يحمل الملف شيئاً يُفتح فعلاً؟
     *
     * القرص والمسار معاً: صفّ ناقص (رفع انقطع بعد كتابة المسار)
     * يجب أن يُقرأ «بلا ملف» لا أن يولّد رابطاً لـ404.
     */
    public function hasFile(): bool
    {
        return filled($this->disk) && filled($this->path);
    }

    /**
     * هل الملف في فترة حجر؟
     *
     * الحجر موجود فلم تكتمل فحصته. رابط التنزيل يُرفض ما دامت
     * `quarantined_until` في المستقبل، فالرفع متاح للقراءة أما
     * الحكم عليه فليس.
     */
    public function isQuarantined(): bool
    {
        return $this->quarantined_until !== null
            && $this->quarantined_until->isFuture();
    }

    /**
     * الملف خارج الحجر: صفر أو انتهت المدة أو لم يُحجر أصلاً.
     *
     * لا تعني «جاهز للفتح». الفتح يحتاج أيضاً `scan_result = clean`،
     * والفرق بين الشرطين هو ما يمنع تعطّل أداة الفحص من فتح كل
     * شيء بعد انتهاء المهلة.
     */
    public function isCleared(): bool
    {
        return ! $this->isQuarantined();
    }

    /**
     * الملف جاهز للفتح: انتهى الحجر *و* فُحص وطهر.
     */
    public function isReadable(): bool
    {
        return $this->isCleared()
            && $this->scan_result === DocumentScanResult::CLEAN;
    }

    /**
     * الوصف المختصر المضمَّن في الحمولة.
     *
     * ليس `is_quarantined` وحدها: العميل يحتاج أن يعرف أن هناك
     * ملفاً أصلاً ليعرض زراً، واسمه الأصلي ليصنّفه في القائمة.
     *
     * @return array<string, mixed>
     */
    public function filePayload(): array
    {
        return [
            'has_file' => $this->hasFile(),
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'checksum' => $this->checksum,
            'uploaded_at' => $this->uploaded_at?->toIso8601String(),
            'uploaded_by' => $this->uploaded_by,
            'quarantined' => $this->isQuarantined(),
            'quarantined_until' => $this->quarantined_until?->toIso8601String(),
            'scan_result' => $this->scan_result,
            'scan_engine' => $this->scan_engine,
            'scanned_at' => $this->scanned_at?->toIso8601String(),
            // `is_readable` هو الشرط الوحيد الذي يفتح رابطاً: القارئ
            // لا يحتاج أن يجمع الشرطين بنفسه ويخطئ في شروطه.
            'is_readable' => $this->isReadable(),
        ];
    }
}
