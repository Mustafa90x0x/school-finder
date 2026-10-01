<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نتيجة فحص ملفات المستندات (P1.7 — البقيّة).
 *
 * حتى الآن كانت `quarantined_until` قفلاً زمنياً فقط: لا شيء يفحص
 * البايتات، ولا شيء يعرف إن فُحص الملف أصلاً. هذه الأعمدة تجعل
 * الفحص **قراراً مسجَّلاً** لا عدّاداً:
 *
 *  - `scan_result` ثلاث قيم لا قيمتان، والفارق تشغيلي:
 *    `clean` (فُحص وطهر) / `infected` (فُحص ووجد) /
 *    `unavailable` (لم يُفحص — الأداة غائبة). آخر الحالة خطرة إن
 *    عوملت كـ`clean`، فتعطّل الأداة يصير باب تجاوز.
 *  - `scanned_at` يسمح بتمييز «لم يُفحص بعد» عن «فُحص وبقي
 *    محبوساً» بعد انتهاء المهلة.
 *
 * `scan_result` nullable: صفّ بلا ملف ليس له حكم فحص. والصفر في
 * Enum ليس قيمة صالحة في PHP، فالسلسلة أسلم من التعداد هنا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_documents', function (Blueprint $table) {
            $table->string('scan_result', 20)->nullable()->after('quarantined_until');
            $table->string('scan_engine', 40)->nullable()->after('scan_result');
            $table->string('scan_detail', 255)->nullable()->after('scan_engine');
            $table->timestamp('scanned_at')->nullable()->after('scan_detail');

            // الفهرس على النتيجة لا على النص: البحث يكون «ما الذي
            // لم يُفحص» لا «ما الذي يحمل كلمة معيّنة».
            $table->index(['organization_id', 'scan_result'], 'app_docs_org_scan');
        });
    }

    public function down(): void
    {
        Schema::table('application_documents', function (Blueprint $table) {
            $table->dropIndex('app_docs_org_scan');

            foreach (['scanned_at', 'scan_detail', 'scan_engine', 'scan_result'] as $column) {
                $table->dropColumn($column);
            }
        });
    }
};
