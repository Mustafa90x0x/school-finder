<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M06 S03 — الصفحة العامة للفرع. الفرع ككيان تشغيلي يبقى في جدول branches (سجل الإعدادات)؛
 * هنا فقط ما يُعرض لولي الأمر: الوصف، مواعيد الاستقبال، صورة الغلاف.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_public_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('public_description')->nullable();
            $table->text('public_description_en')->nullable();
            $table->string('reception_hours', 160)->nullable();
            $table->foreignId('cover_media_id')->nullable()->constrained('organization_media')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_public_profiles');
    }
};
