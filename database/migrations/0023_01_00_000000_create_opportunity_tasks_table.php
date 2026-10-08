<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * C-4: المهام كيان مستقل على الفرصة (PDF ص 6 و13).
     *
     * الحالة أربع فقط: open · in_progress · done · cancelled.
     * دلاء الاستحقاق (متأخرة · اليوم · هذا الأسبوع · لاحقاً) تُشتق من due_at ولا تُخزَّن.
     * المنجزة والملغاة تبقى في السجل ولا تُحذف.
     */
    public function up(): void
    {
        Schema::create('opportunity_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('notes')->nullable();
            $table->timestamp('due_at');
            $table->string('status', 20)->default('open');
            $table->text('result')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamp('postponed_at')->nullable();
            $table->string('postpone_reason', 500)->nullable();
            $table->unsignedSmallInteger('postpone_count')->default(0);
            $table->timestamps();

            $table->index(['organization_id', 'status', 'due_at']);
            $table->index(['opportunity_id', 'status']);
            $table->index(['assigned_to', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_tasks');
    }
};
