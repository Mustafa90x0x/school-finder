<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M03 S02/S03 — دورة حياة الموعد حسب التصميم (أعمدة مضافة فقط):
     * - عدد الحاضرين المتوقع (تفاصيل الزيارة).
     * - إعادة الجدولة «تعديل مؤرخ لا موعد جديد»: الموعد السابق وعدد مرات إعادة الجدولة.
     * - الحضور/عدم الحضور: من سجّله ومتى، ونتيجة الزيارة نصاً (منفصلة عن ملاحظات الحجز).
     * - الإلغاء «لا يُسجَّل بلا سبب»: متى ومن ألغى، وطرف الإلغاء (ولي الأمر / المدرسة).
     * قيم status/result في /api/v1 لم تتغير.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->unsignedTinyInteger('expected_attendees')->nullable()->after('location');
            $table->timestamp('previous_scheduled_at')->nullable()->after('scheduled_at');
            $table->unsignedSmallInteger('rescheduled_count')->default(0)->after('previous_scheduled_at');
            $table->text('outcome_notes')->nullable()->after('result');
            $table->timestamp('outcome_recorded_at')->nullable()->after('outcome_notes');
            $table->foreignId('outcome_recorded_by')->nullable()->after('outcome_recorded_at')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('cancel_reason');
            $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            $table->string('cancelled_by_party', 20)->nullable()->after('cancelled_by');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('outcome_recorded_by');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn([
                'expected_attendees', 'previous_scheduled_at', 'rescheduled_count', 'outcome_notes',
                'outcome_recorded_at', 'cancelled_at', 'cancelled_by_party',
            ]);
        });
    }
};
