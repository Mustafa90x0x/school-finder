<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * تسجيل مكالمة على الفرصة (لوحة التصميم ص 7–8: «تسجيل مكالمة» ونشاط «مكالمة صادرة · تم الرد — … · 4 دقائق»).
     * المكالمة نشاط في الرحلة: لا تغيّر المرحلة ولا تصير مصدر اكتساب.
     * مفردة «نتيجة الاتصال» من قواعد العملاء لم تُعتمد بعد — تُخزَّن هنا حقيقتان فقط:
     * هل رُدّ على المكالمة (connected) وملخص مكتوب (summary).
     */
    public function up(): void
    {
        Schema::create('opportunity_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 8)->default('out');
            $table->boolean('connected')->default(true);
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->string('summary', 500)->nullable();
            $table->timestamp('called_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['opportunity_id', 'called_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_calls');
    }
};
