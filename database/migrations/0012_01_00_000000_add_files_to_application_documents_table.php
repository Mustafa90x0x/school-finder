<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ملفات مستندات الطلب (P1.7).
 *
 * حتى الآن كان `application_documents` صفّ قائمة تدقيق لا ملفاً:
 * `key` و`required` و`status`، ولا عمود مسار ولا حجم ولا نوع. فلم
 * يكن للمقدّم ما يضع فيه نسخة ممسوحة، وللمقبول ما يفتحه.
 *
 * القيم كلها nullable عدا `key`:
 *
 *  - المستند قد يكون مطلوباً ولم يُرفع بعد. الرفع ليس شرط وجود
 *    الصفّ، والصفّ ليس شرط الرفع. دمجهما يجعل «مطلوب» تعني
 *    «مرفوع» فتصير القائمة حالة رفع لا حالة مراجعة.
 *  - `disk` و`path` nullable معاً: مستند بلا ملف له `status`
 *    meaningful (missing/submitted/approved) ولا شيء يُشغّل به.
 *
 * `checksum` (SHA-256) لا `md5`: تحقّق سلامة لا تلاعب. الملفات
 * تُقدَّم كما رفعها المقدّم وتُوثَّق كما صارت، فالفرق بينهما يعني
 * تبديلاً.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_documents', function (Blueprint $table) {
            $table->string('disk', 40)->nullable()->after('name');
            $table->string('path', 500)->nullable()->after('disk');
            $table->string('original_name', 255)->nullable()->after('path');
            $table->string('mime_type', 120)->nullable()->after('original_name');
            $table->unsignedBigInteger('size_bytes')->nullable()->after('mime_type');
            $table->string('checksum', 64)->nullable()->after('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->after('checksum')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('uploaded_at')->nullable()->after('uploaded_by');
            $table->timestamp('quarantined_until')->nullable()->after('uploaded_at');

            $table->index(['organization_id', 'disk', 'path'], 'app_docs_org_disk_path');
        });
    }

    public function down(): void
    {
        Schema::table('application_documents', function (Blueprint $table) {
            $table->dropIndex('app_docs_org_disk_path');
            $table->dropConstrainedForeignId('uploaded_by');

            foreach ([
                'quarantined_until', 'uploaded_at', 'checksum',
                'size_bytes', 'mime_type', 'original_name', 'path', 'disk',
            ] as $column) {
                $table->dropColumn($column);
            }
        });
    }
};
