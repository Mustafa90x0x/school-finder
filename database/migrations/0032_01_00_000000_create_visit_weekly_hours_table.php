<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M03 S04 — ساعات العمل الأسبوعية لكل فرع (سبعة صفوف: sat…fri).
     * يوم مغلق = is_open false. الفرع بلا صفوف = «لا توافر مضبوطاً بعد».
     */
    public function up(): void
    {
        Schema::create('visit_weekly_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('weekday', 3);
            $table->boolean('is_open')->default(true);
            $table->string('opens_at', 5)->nullable();
            $table->string('closes_at', 5)->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'weekday']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_weekly_hours');
    }
};
