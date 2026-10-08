<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** إصدار ملف لمستند طلب، بنتيجة مراجعته (M04 S03 T2). */
class ApplicationDocumentVersion extends Model
{
    protected $table = 'application_document_versions';

    protected $fillable = [
        'organization_id', 'application_id', 'application_document_id', 'version',
        'original_name', 'mime_type', 'size_bytes', 'uploaded_by', 'uploaded_at',
        'review_status', 'reviewed_by', 'reviewed_at', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'size_bytes' => 'integer',
            'uploaded_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M04';
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ApplicationDocument::class, 'application_document_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** يسجّل إصداراً جديداً من بيانات الملف الحالي للمستند (بعد الرفع). */
    public static function recordUpload(ApplicationDocument $document, ?int $userId): self
    {
        return static::create([
            'organization_id' => $document->organization_id,
            'application_id' => $document->application_id,
            'application_document_id' => $document->id,
            'version' => (int) static::where('application_document_id', $document->id)->max('version') + 1,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'size_bytes' => $document->size_bytes,
            'uploaded_by' => $userId,
            'uploaded_at' => $document->uploaded_at ?? now(),
            'review_status' => 'pending',
        ]);
    }
}
