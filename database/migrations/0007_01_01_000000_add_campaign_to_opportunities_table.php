<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إسناد العملاء المحتملين إلى الحملات (M07 S03 / M08 S03).
     * الإسناد يدوي — ما لم يُنسَب يبقى «غير منسوب» ولا يُوزَّع تلقائياً على الحملات.
     */
    public function up(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->foreignId('campaign_id')->nullable()->after('academic_year_id')
                ->constrained('ads_campaigns')->nullOnDelete();

            $table->index(['organization_id', 'campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'campaign_id']);
            $table->dropConstrainedForeignId('campaign_id');
        });
    }
};