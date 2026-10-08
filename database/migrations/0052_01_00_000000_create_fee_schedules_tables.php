<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * دليل الرسوم بإصدارات (لوحة التصميم M05 S03).
     *
     * الإصدار: مسودة ← معتمد (لا يُعدَّل في مكانه) ← متاح للنشر. اعتماد إصدار جديد للعام نفسه
     * يجعل السابق «إصداراً سابقاً» (superseded). البنود تتبع الإصدار، والمصروفات التي تختلف
     * حسب الصف تُحفظ لكل فرع وصف في fee_schedule_amounts.
     * جدول fees القديم يبقى كما هو (عقد /api/v1/seats/fees).
     */
    public function up(): void
    {
        Schema::create('fee_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            // draft | approved | superseded
            $table->string('status', 20)->default('draft');
            $table->date('effective_from')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('copied_from_id')->nullable()->constrained('fee_schedules')->nullOnDelete();
            // تزامن التحرير (Optimistic Concurrency): يزيد مع كل تعديل على المسودة.
            $table->unsignedInteger('lock_version')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'academic_year_id', 'version'], 'fee_schedules_org_year_version_uq');
        });

        Schema::create('fee_schedule_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            // null = يختلف حسب الصف (fee_schedule_amounts)
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('periodicity', 20)->default('once');
            $table->boolean('mandatory')->default(true);
            $table->date('effective_from')->nullable();
            $table->string('scope', 30)->default('all_grades');
            $table->string('scope_note', 160)->nullable();
            $table->boolean('collect_online')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('fee_schedule_amounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_schedule_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 80);
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['fee_schedule_item_id', 'branch_id', 'grade'], 'fee_schedule_amounts_item_branch_grade_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_schedule_amounts');
        Schema::dropIfExists('fee_schedule_items');
        Schema::dropIfExists('fee_schedules');
    }
};
