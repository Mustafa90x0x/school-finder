<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* M06 S05 — نوع العنصر (مرفق/خدمة/خدمة رقمية)، نطاق الإتاحة بالفروع، وملاحظة الحالة («حسب الخط»). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_facilities', function (Blueprint $table) {
            $table->string('kind', 20)->default('facility')->after('type');
            $table->json('branch_ids')->nullable()->after('kind');
            $table->string('status_note', 80)->nullable()->after('status');
            $table->unsignedInteger('sort')->default(0)->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('organization_facilities', function (Blueprint $table) {
            $table->dropColumn(['kind', 'branch_ids', 'status_note', 'sort']);
        });
    }
};
