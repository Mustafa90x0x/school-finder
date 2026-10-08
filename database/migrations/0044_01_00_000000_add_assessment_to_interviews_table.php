<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * سجلّ التقييم (ص 18/21): المقابلة القائمة صارت نوعاً من «سجلّات التقييم».
     * kind = مكوّن التقييم (المقابلات القديمة parent_interview)، والحضور والنتيجة
     * والتوصية والاعتماد أحداث مستقلة بوقتها ومنفذها. result القديم يبقى كما هو.
     */
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            $table->string('kind', 40)->default('parent_interview');
            $table->timestamp('attended_at')->nullable();
            $table->foreignId('attendance_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('outcome', 120)->nullable();
            // recommended · not_recommended · needs_review
            $table->string('recommendation', 20)->nullable();
            $table->text('internal_note')->nullable();
            $table->foreignId('outcome_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('outcome_recorded_at')->nullable();
            $table->foreignId('outcome_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('outcome_approved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('interviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_recorded_by');
            $table->dropConstrainedForeignId('outcome_recorded_by');
            $table->dropConstrainedForeignId('outcome_approved_by');
            $table->dropColumn(['kind', 'attended_at', 'outcome', 'recommendation', 'internal_note', 'outcome_recorded_at', 'outcome_approved_at']);
        });
    }
};
