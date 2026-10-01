<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الطلبات (التقديم والقبول M04).
     * طلب واحد لكل فرصة في العام نفسه (قيّد المستوى: unique(opportunity_id, academic_year_id)).
     * الحالة الواحدة للطلب من config('schoolfinder.application.statuses').
     */
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();

            $table->string('status', 20)->default('draft')->index();
            $table->string('grade', 40)->nullable();
            $table->string('first_name', 60)->nullable();
            $table->string('last_name', 60)->nullable();
            $table->string('english_name', 80)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('guardian_name', 80)->nullable();
            $table->string('guardian_relation', 40)->nullable();

            // قرار القبول — كيان مشروع بذاته (لا يُشتق من المستندات ولا من التقييم).
            $table->string('decision_type', 20)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('seat_hold_until')->nullable();

            $table->text('notes')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->unique(['opportunity_id', 'academic_year_id']);
            $table->index(['organization_id', 'status']);
            $table->index(['branch_id', 'status', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};