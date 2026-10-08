<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * معالج إنشاء الحملة حسب تصميم M07 S02–S05:
     *   1. الاستهداف والنتيجة   2. المحتوى الإبداعي   3. الباقة والجدولة والدفع   4. المراجعة والنشر
     *
     * أعمدة مضافة فقط؛ لا يُحذف شيء. الحقول القديمة (target_grades / target_branches / objective)
     * باقية لعقد /api/v1، وتُملأ من الحقول الجديدة حيث يلزم (الفرع ← target_branches، النتيجة ← objective).
     */
    public function up(): void
    {
        Schema::table('ads_campaigns', function (Blueprint $table) {
            // الخطوة 1 — الاستهداف والنتيجة
            $table->string('outcome', 30)->nullable()->after('objective');
            $table->foreignId('branch_id')->nullable()->after('outcome')->constrained()->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->after('branch_id')->constrained()->nullOnDelete();
            $table->string('governorate', 40)->nullable()->after('academic_year_id');
            $table->string('area', 60)->nullable()->after('governorate');
            $table->json('neighborhoods')->nullable()->after('area');
            $table->json('stages')->nullable()->after('neighborhoods');
            $table->json('curricula')->nullable()->after('stages');

            // الخطوة 2 — المحتوى الإبداعي
            $table->string('headline', 80)->nullable()->after('curricula');
            $table->text('body')->nullable()->after('headline');
            $table->string('cta', 30)->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('ads_campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('academic_year_id');
            $table->dropColumn(['outcome', 'governorate', 'area', 'neighborhoods', 'stages', 'curricula', 'headline', 'body', 'cta']);
        });
    }
};
