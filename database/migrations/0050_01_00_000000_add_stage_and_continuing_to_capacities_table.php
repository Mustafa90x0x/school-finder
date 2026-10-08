<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * مصفوفة المقاعد (لوحة التصميم M05 S01):
     * - stage: مرحلة الصف لتجميع المصفوفة (kg/primary/prep/secondary)؛ null = «مرحلة غير محددة».
     * - continuing: الطلاب القائمون (المستمرون من العام السابق) الذين يشغلون مقاعد بلا طلب قبول.
     *   المسجلون في المعادلة = القائمون + الجدد من القبول (طلبات «مسجّل»).
     */
    public function up(): void
    {
        Schema::table('capacities', function (Blueprint $table) {
            $table->string('stage', 20)->nullable()->after('grade');
            $table->unsignedInteger('continuing')->default(0)->after('approved');
        });
    }

    public function down(): void
    {
        Schema::table('capacities', function (Blueprint $table) {
            $table->dropColumn(['stage', 'continuing']);
        });
    }
};
