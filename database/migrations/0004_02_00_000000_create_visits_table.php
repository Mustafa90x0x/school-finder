<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الزيارات والمواعيد (M03) — حالة الزيارة من config('schoolfinder.visit.statuses').
     * الزيارة اختيارية في الرحلة ولا تُحسب ضمن عدادات الفرص.
     */
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();

            $table->timestamp('scheduled_at');
            $table->unsignedInteger('duration_minutes')->default(45);
            $table->string('location', 120)->nullable();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('status', 20)->default('scheduled')->index();

            // result بعد الإكمال: attended / no_show / pending
            $table->string('result', 20)->default('pending');
            $table->string('cancel_reason', 200)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'scheduled_at']);
            $table->index(['opportunity_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};