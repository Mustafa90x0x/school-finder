<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * بند الرسوم (M05 S30) — رسم قبول / تسجيل / قسط، مرتبط بالفرع والصف
     * (الصف قابل للترك) والعام الدراسي.
     */
    public function up(): void
    {
        Schema::create('fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();

            $table->string('name', 120);
            $table->string('kind', 30)->default('admission'); // admission | registration | installment
            $table->string('grade', 80)->nullable();
            $table->decimal('amount', 12, 2);
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->index(['organization_id', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fees');
    }
};