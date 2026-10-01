<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * السعات المعتمدة (M05 S10) — السطر لكل فرع+عام+صف.
     * المعادلة المعتمدة: المتاح = المعتمدة − المسجّلون − الحجوزات الفعّالة.
     */
    public function up(): void
    {
        Schema::create('capacities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 80);

            $table->unsignedInteger('approved')->default(0);

            // «خفض السعة تحت الاشتغال الحالي يمنع ويُمرَّ باستثناء موثق»
            $table->text('exception_note')->nullable();
            $table->string('status', 20)->default('active');

            $table->timestamps();

            $table->unique(['branch_id', 'academic_year_id', 'grade']);
            $table->index(['organization_id', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capacities');
    }
};