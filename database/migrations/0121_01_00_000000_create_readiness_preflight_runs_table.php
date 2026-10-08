<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * جاهزية التشغيل — «فحص ما قبل التشغيل» (لوحة التصميم ص 80).
     *
     * كل تشغيل صفّ: من شغّله ومتى، ونطاقه (الفروع والعام)، ونتيجته (حاجب/تنبيه/مطابق) مع البنود
     * كما وُجدت لحظتها. لا تُحفظ نسخة من الإعدادات نفسها — البنود فقط، ليُعرض «آخر تشغيل» ويُقرّ.
     * الإقرار (acknowledged_*) مسموح فقط بلا حاجب، ويُقيَّد في سجل التدقيق باسم من أقرّه.
     */
    public function up(): void
    {
        Schema::create('readiness_preflight_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('run_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ran_at');
            $table->unsignedSmallInteger('blockers')->default(0);
            $table->unsignedSmallInteger('warnings')->default(0);
            $table->unsignedSmallInteger('passes')->default(0);
            $table->json('scope')->nullable();
            $table->json('findings');
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'ran_at'], 'preflight_runs_org_ran_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('readiness_preflight_runs');
    }
};
