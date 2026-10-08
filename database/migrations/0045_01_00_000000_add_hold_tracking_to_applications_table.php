<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * تتبّع حجز المقعد (ص 19/23): بدء الحجز وتحريره وتمديده مع السبب.
     * seat_hold_until / hold_expired_at القائمان يبقيان مرجع معادلة SeatService.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->timestamp('hold_started_at')->nullable();
            $table->timestamp('hold_released_at')->nullable();
            $table->string('hold_release_reason', 255)->nullable();
            $table->timestamp('hold_extended_at')->nullable();
            $table->string('hold_extension_reason', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['hold_started_at', 'hold_released_at', 'hold_release_reason', 'hold_extended_at', 'hold_extension_reason']);
        });
    }
};
