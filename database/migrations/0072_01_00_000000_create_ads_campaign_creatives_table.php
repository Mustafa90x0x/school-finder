<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * نسخ المحتوى الإبداعي لحملة منشورة (M07 S03 · الإعداد): النسخة «أ» هي ما يُعرض الآن،
     * وكل نسخة تُضاف بعد الإطلاق تعديل جوهري يحفظ إصداراً جديداً ويبقى «قيد المراجعة»
     * حتى تراجعها المنصة (مراجعة خارجية — لا تُعتمد من هنا).
     * status: live · in_review · rejected · retired
     */
    public function up(): void
    {
        Schema::create('ads_campaign_creatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained('ads_campaigns')->cascadeOnDelete();
            $table->string('label', 4);
            $table->string('headline', 60);
            $table->string('body', 150);
            $table->string('cta', 40);
            $table->string('image_path', 255)->nullable();
            $table->string('status', 20)->default('in_review');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ads_campaign_creatives');
    }
};
