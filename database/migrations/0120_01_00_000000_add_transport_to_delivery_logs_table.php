<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M12 «سجل التسليم» (لوحة التصميم ص 78): لكل رسالة منفّذ وطريق إرسال وسبب فشل معروض.
     *
     * - sent_by: العضو الذي نفّذ الإرسال أو سجّله (null = غير مسجَّل في السجلات القديمة).
     * - transport: manual = سجّله عضو بعد إرساله بنفسه (لا موفر متصل)، provider = عبر موفر موصول.
     *   الصفوف القديمة تبقى null («غير محدد») — لا يُخترع لها طريق.
     * - failure_reason: رمز سبب الفشل (channel_disabled · outside_window · invalid_recipient ·
     *   recipient_opted_out · other) بجانب نص error القائم.
     * - attempts: عدد المحاولات — إعادة المحاولة تعدّل الصف نفسه ولا تنشئ رسالة مكررة.
     */
    public function up(): void
    {
        Schema::table('delivery_logs', function (Blueprint $table) {
            $table->foreignId('sent_by')->nullable()->after('direction')->constrained('users')->nullOnDelete();
            $table->string('transport', 20)->nullable()->after('sent_by');
            $table->string('failure_reason', 40)->nullable()->after('error');
            $table->unsignedSmallInteger('attempts')->default(1)->after('failure_reason');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sent_by');
            $table->dropColumn(['transport', 'failure_reason', 'attempts']);
        });
    }
};
