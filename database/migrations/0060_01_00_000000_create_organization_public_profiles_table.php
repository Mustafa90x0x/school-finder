<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M06 S02/S04/S07 — بيانات الصفحة العامة التي لا تملكها الإعدادات التشغيلية:
 * الاسم القانوني، المدينة، لغات العرض، الروابط الاجتماعية، النصوص الإنجليزية، سياسة القبول المعلنة،
 * وقرار «إعادة للتعديل» على طلب المراجعة. جدول مستقل (1:1) حتى لا يتشعب جدول organizations المشترك.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_public_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('legal_name', 160)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('display_languages', 10)->default('ar');
            $table->json('social_links')->nullable();
            $table->text('description_en')->nullable();
            $table->text('about_en')->nullable();
            $table->text('admission_policy')->nullable();
            $table->timestamp('review_returned_at')->nullable();
            $table->foreignId('review_returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_return_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_public_profiles');
    }
};
