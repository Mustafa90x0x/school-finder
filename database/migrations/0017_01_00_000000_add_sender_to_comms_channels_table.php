<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M12 «القنوات والتفضيلات»: لكل قناة عنوان/اسم مرسل معتمد (البريد: عنوان المرسل،
     * SMS: اسم المرسل، WhatsApp: رقم الأعمال). عمود مضاف فقط.
     */
    public function up(): void
    {
        Schema::table('comms_channels', function (Blueprint $table) {
            $table->string('sender', 160)->nullable()->after('adapter');
        });
    }

    public function down(): void
    {
        Schema::table('comms_channels', function (Blueprint $table) {
            $table->dropColumn('sender');
        });
    }
};
