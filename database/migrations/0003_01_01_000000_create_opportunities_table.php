<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الفرص (العملاء المحتملون M02).
     * كيان مستقل — لا يخلط مع الاستفسارات ولا مع الطلبات.
     * الحالة الواحدة للفرصة من config('schoolfinder.opportunity.stages').
     */
    public function up(): void
    {
        Schema::create('opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();

            // الحالة الواحدة (لوحة المراحل) — وليس "المرحلة/الصف".
            $table->string('status', 20)->default('new')->index();

            // المرحلة / الصف المستهدف (العلاقة: فرصة × فرع × مرحلة/صف × عام).
            $table->string('grade', 40);

            // ملف العميل الموحد — أحد عشر حقلاً (النموذج الموحد) معدًلاً لمرحلة الفرصة.
            $table->string('first_name', 60);
            $table->string('last_name', 60)->nullable();
            $table->string('english_name', 80)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('phone', 20)->index();
            $table->string('email', 120)->nullable();
            $table->string('guardian_name', 80)->nullable();
            $table->string('guardian_relation', 40)->nullable();

            // أول تواصل (مصدر الفرصة) — لا يُؤخذ من الاستفسار.
            $table->string('source', 20)->default('other');
            $table->text('notes')->nullable();

            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('next_follow_up_at')->nullable()->index();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['branch_id', 'status']);
            $table->index(['organization_id', 'academic_year_id', 'grade']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities');
    }
};