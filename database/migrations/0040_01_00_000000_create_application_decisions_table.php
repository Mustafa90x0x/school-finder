<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إصدارات القرار (لوحة التصميم ص 19/22): «تعديل القرار لا يمحو القرار السابق؛
     * يُحفظ كل إصدار بسببه وتاريخه ومصدره». أعمدة applications.decision_* تبقى
     * القرار النافذ (عقد الـ API القائم)، وهذا الجدول تاريخه.
     */
    public function up(): void
    {
        Schema::create('application_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('decision_type', 20);
            $table->text('reason')->nullable();
            $table->timestamp('offer_valid_until')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at');
            // manual (شاشة القرار) · revision (تعديل) · legacy (المسار القديم POST /decision)
            $table->string('source', 20)->default('manual');
            $table->string('guardian_response', 20)->nullable();
            $table->timestamp('guardian_responded_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();

            $table->unique(['application_id', 'version'], 'app_decisions_app_version_unique');
            $table->index(['organization_id', 'decision_type'], 'app_decisions_org_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_decisions');
    }
};
