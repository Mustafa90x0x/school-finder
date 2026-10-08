<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M03 S04 التوافر — إعدادات الحجز لكل فرع:
     * - السعة المتزامنة للفرع (null = لم تُضبط بعد؛ لا تكون صفراً — الإيقاف حالة معلنة لا سعة صفر).
     * - إيقاف الحجز للفرع: يمنع الجديد ولا يلغي القائم.
     */
    public function up(): void
    {
        Schema::create('visit_branch_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('concurrent_capacity')->nullable();
            $table->timestamp('booking_paused_at')->nullable();
            $table->foreignId('booking_paused_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_branch_settings');
    }
};
