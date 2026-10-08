<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M07 — ملف الحملة (S03) وقائمة الحملات (S01):
     *  - version: رقم إصدار الحملة؛ كل تعديل جوهري بعد الإطلاق (الاستهداف · المادة · الباقة) يرفعه.
     *  - copied_from_id: «نسخ إلى مسودة» من حملة أخرى.
     *  - ترقية الباقة بعد النشر إجراء مستقل يُسجَّل منفذه وتوقيته (package_changed_*)، وقد ينتظر
     *    فاتورة لم تُحصَّل بعد (pending_package / pending_invoice_id).
     * أعمدة مضافة فقط.
     */
    public function up(): void
    {
        Schema::table('ads_campaigns', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('copied_from_id')->nullable()->index();
            $table->string('pending_package', 20)->nullable();
            $table->foreignId('pending_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestamp('package_changed_at')->nullable();
            $table->foreignId('package_changed_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ads_campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pending_invoice_id');
            $table->dropConstrainedForeignId('package_changed_by');
            $table->dropIndex(['copied_from_id']);
            $table->dropColumn(['version', 'copied_from_id', 'pending_package', 'package_changed_at']);
        });
    }
};
