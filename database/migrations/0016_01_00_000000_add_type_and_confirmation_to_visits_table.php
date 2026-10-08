<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * تقويم M03 حسب التصميم: كل موعد يحمل «نوع الموعد» (زيارة مدرسية / مكالمة مجدولة / لقاء مرئي)
     * وحالة «مؤكدة» بين «محجوزة» و«تمت». أعمدة مضافة فقط؛ قيم status في /api/v1 لم تتغير
     * (scheduled · completed · cancelled)، والتأكيد طابع زمني على الموعد المجدول.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->string('type', 30)->default('school_visit')->after('branch_id');
            $table->timestamp('confirmed_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropColumn(['type', 'confirmed_at']);
        });
    }
};
