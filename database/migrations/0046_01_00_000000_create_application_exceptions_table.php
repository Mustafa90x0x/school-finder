<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الاستثناءات (ص 19/23): انتهاء العرض أو الحجز، والانسحاب، وإلغاء التسجيل —
     * لكل منها سبب ومنفذ وأثر محفوظ. سجلّ مستقل لا يُعدَّل.
     */
    public function up(): void
    {
        Schema::create('application_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            // offer_expired · hold_expired · withdrawal · enrollment_cancelled
            $table->string('kind', 30);
            $table->text('reason');
            // hold_released · withdrawn · recorded
            $table->string('effect', 30)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->index(['application_id', 'kind'], 'app_exceptions_app_kind');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_exceptions');
    }
};
