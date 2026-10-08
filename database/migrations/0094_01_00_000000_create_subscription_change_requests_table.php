<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M10 S03 (ص 59) — «طلب التغيير من غير المفوض يبقى طلبًا معلقًا ولا ينفذ».
     * pending → applied (نفّذه صاحب تفويض مالي m10.record) | rejected (بسبب) | canceled (سحبه مقدّمه).
     * لا تنفيذ من هنا إلا عبر BillingService::subscribe بعد المعاينة.
     */
    public function up(): void
    {
        Schema::create('subscription_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->foreignId('to_plan_id')->constrained('subscription_plans')->cascadeOnDelete();
            $table->string('period', 12)->default('monthly');
            $table->string('status', 20)->default('pending')->index();
            $table->text('note')->nullable();
            $table->text('decision_reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_change_requests');
    }
};
