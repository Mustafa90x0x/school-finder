<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* M06 S09 — إشارات الاهتمام التي شاركها المتابع (المرحلة والفرع) — تُعرض مجمعة فقط. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_followers', function (Blueprint $table) {
            $table->string('interest_stage', 20)->nullable()->after('source');
            $table->foreignId('branch_id')->nullable()->after('interest_stage')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('organization_followers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn('interest_stage');
        });
    }
};
