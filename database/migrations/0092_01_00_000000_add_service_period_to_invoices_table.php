<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M10 S04 (ص 60) — عمود «الفترة» في الفواتير: فترة الخدمة التي تغطيها الفاتورة.
     * فارغة للفواتير القديمة (لا تُشتق ولا تُخترع)؛ تُكتب لفواتير الاشتراك الجديدة من started_at/renews_at.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['period_start', 'period_end']);
        });
    }
};
