<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الخصومات والمنح (لوحة التصميم M05 S04).
     *
     * القاعدة: نوع · قيمة · شروط أهلية · حدود استخدام · اعتماد. القيم غير المضبوطة تبقى null
     * وتُعرض بين قوسين — لا نسبة ولا حدّ مفترض. القاعدة المعتمدة لا تُعدَّل في مكانها؛
     * تُستبدل بإصدار جديد (supersedes_id).
     * الاستحقاق: ربط قاعدة معتمدة بطلب، مع نتيجة التحقق من الأهلية والإصدار المالي المقروء.
     */
    public function up(): void
    {
        Schema::create('discount_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stage', 20)->nullable();
            $table->string('name', 120);
            $table->string('kind', 20);
            $table->decimal('value', 12, 2)->nullable();
            $table->string('eligibility', 30);
            $table->string('eligibility_text', 255)->nullable();
            $table->date('eligibility_deadline')->nullable();
            $table->unsignedSmallInteger('eligibility_min_children')->nullable();
            $table->string('usage_limit', 30)->nullable();
            $table->unsignedInteger('usage_limit_count')->nullable();
            // draft | approved | superseded
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('supersedes_id')->nullable()->constrained('discount_rules')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'academic_year_id', 'status'], 'discount_rules_org_year_status_idx');
        });

        Schema::create('discount_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('discount_rule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_schedule_id')->nullable()->constrained('fee_schedules')->nullOnDelete();
            // pending_proof | applied | not_eligible
            $table->string('status', 20)->default('pending_proof');
            $table->string('result_code', 40)->nullable();
            $table->text('result_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['discount_rule_id', 'application_id'], 'discount_entitlements_rule_app_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_entitlements');
        Schema::dropIfExists('discount_rules');
    }
};
