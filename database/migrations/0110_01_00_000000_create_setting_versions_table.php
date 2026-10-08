<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M11 — إصدارات السياسات ذات الأثر الرسمي (سياسة القبول S04).
     * كل حفظ لقيمة في الشاشة أو حقل إضافي يُنشئ إصداراً جديداً بتاريخ سريان ولقطة القيم،
     * فلا يُعاد كتابة ما سبق بصمت.
     */
    public function up(): void
    {
        Schema::create('setting_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('page', 30);
            $table->unsignedInteger('version');
            $table->date('effective_from');
            $table->json('snapshot')->nullable();
            $table->json('changed_keys')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'page', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setting_versions');
    }
};
