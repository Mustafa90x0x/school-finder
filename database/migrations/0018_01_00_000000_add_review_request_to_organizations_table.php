<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M06 «المعاينة والنشر» حسب التصميم: مسودة ← إرسال للمراجعة ← اعتماد ونشر.
     * طلب المراجعة يُسجل هنا ويُمسح عند النشر. أعمدة مضافة فقط.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->timestamp('review_requested_at')->nullable()->after('published_rev');
            $table->foreignId('review_requested_by')->nullable()->after('review_requested_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('review_requested_by');
            $table->dropColumn('review_requested_at');
        });
    }
};
