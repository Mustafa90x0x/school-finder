<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * «طلب استكمال» (ص 17/20): طلب مسجَّل على مستند ناقص أو مرفوض. يُغلق
     * (fulfilled_at) عند رفع بديل. الملاحظة داخلية ولا تخرج في قالب تواصل
     * دون اختيار صريح — لا إرسال تلقائي.
     */
    public function up(): void
    {
        Schema::create('application_completion_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_document_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at');
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamps();

            $table->index(['application_id', 'requested_at'], 'app_completion_app_requested');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_completion_requests');
    }
};
