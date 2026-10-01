<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * البرامج التعليمية في ملف المؤسسة M06.
     */
    public function up(): void
    {
        Schema::create('organization_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('stage', 20)->default('initial');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['organization_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_programs');
    }
};