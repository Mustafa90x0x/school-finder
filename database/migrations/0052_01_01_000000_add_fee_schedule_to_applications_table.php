<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * «يحفظ كل طلب الإصدار المالي الذي اعتمد عليه» (M05 S03): يُختم عند إرسال الطلب
     * بالإصدار المعتمد الساري لعامه، ولا يتغيّر بصدور إصدار أحدث.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->foreignId('fee_schedule_id')->nullable()->constrained('fee_schedules')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fee_schedule_id');
        });
    }
};
