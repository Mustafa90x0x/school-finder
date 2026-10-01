<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الإعدادات M11 — 14 شاشة (S01–S11 + الجاهزية S12 بثلاث بطاقات).
     * قيم الأرقام في S03…S10 أمثلة توضيحية من المرجع تُحوَّل للتحرير عبر
     * organization_settings ولا تُبنى في الكود قبل اعتماد المؤسسة.
     */
    public function up(): void
    {
        Schema::create('organization_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            $table->string('group', 20)->index(); // s01..s11
            $table->string('key', 60);
            $table->json('value')->nullable();
            $table->boolean('is_default')->default(false);

            $table->timestamps();

            $table->unique(['organization_id', 'key']);
        });

        Schema::create('readiness_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            $table->string('code', 20)->index();          // R01..R10
            $table->string('category', 20);               // technical/accreditation/operations
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('pending'); // pending/in_progress/done/na
            $table->timestamp('done_at')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);

            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('readiness_steps');
        Schema::dropIfExists('organization_settings');
    }
};