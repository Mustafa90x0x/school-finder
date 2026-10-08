<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* M06 S04 — المنهج واللغات وحالة التقديم والصفوف والفروع والوصف الإنجليزي لكل برنامج. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_programs', function (Blueprint $table) {
            $table->string('curriculum', 120)->nullable()->after('stage');
            $table->string('languages', 120)->nullable()->after('curriculum');
            $table->string('admission_status', 20)->default('open')->after('languages');
            $table->json('grades')->nullable()->after('admission_status');
            $table->json('branch_ids')->nullable()->after('grades');
            $table->text('description_en')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('organization_programs', function (Blueprint $table) {
            $table->dropColumn(['curriculum', 'languages', 'admission_status', 'grades', 'branch_ids', 'description_en']);
        });
    }
};
