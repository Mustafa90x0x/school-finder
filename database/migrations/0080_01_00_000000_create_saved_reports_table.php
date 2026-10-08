<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * التقارير المحفوظة (M08 S08 — لوحة التصميم ص 52).
     * «التقرير المحفوظ يخزّن إعداده لا نتائجه»: الشاشة (tab) والمرشحات والفترة فقط،
     * ويعاد حسابه عند كل فتح بصلاحيات من يفتحه لا من حفظه.
     * visibility: private (المالك وحده) · team (أعضاء المؤسسة الذين يملكون m08.screen).
     * الجدولة غير مخزّنة: لا مسار بريد فعلي في النظام بعد (تُعرض معطّلة بسببها).
     */
    public function up(): void
    {
        Schema::create('saved_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('tab', 32);
            $table->text('filters')->nullable();
            $table->string('visibility', 16)->default('private');
            $table->timestamp('last_run_at')->nullable();
            $table->foreignId('last_run_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'user_id'], 'saved_reports_org_user_idx');
            $table->index(['organization_id', 'visibility'], 'saved_reports_org_visibility_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_reports');
    }
};
