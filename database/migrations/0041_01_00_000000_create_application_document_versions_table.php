<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إصدارات المستند (لوحة التصميم ص 17): كل رفع إصدار، ولكل إصدار نتيجة مراجعته.
     * «الإصدار المرفوض يبقى في تاريخ المستند ولا يُحسب ضمن الأعداد». الملف نفسه
     * يُستبدل على القرص (DocumentFileService)، والتاريخ يحفظ بياناته الوصفية.
     */
    public function up(): void
    {
        Schema::create('application_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('original_name', 255)->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('uploaded_at')->nullable();
            // pending · approved · rejected
            $table->string('review_status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['application_document_id', 'version'], 'app_doc_versions_doc_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_document_versions');
    }
};
