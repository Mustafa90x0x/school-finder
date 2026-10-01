<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * التسجيل الفعلي (M05 S20): رقم تسجيل بعد «القرار المقبول»،
     * وانتهاء الحجز (يمنحك المقعد عائدة دون إلغاء القرار).
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('registration_number', 40)->nullable()->unique()
                ->after('seat_hold_until');
            $table->timestamp('registered_at')->nullable()->after('registration_number');
            $table->timestamp('hold_expired_at')->nullable()->after('registered_at');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['registration_number', 'registered_at', 'hold_expired_at']);
        });
    }
};