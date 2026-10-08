<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * إصدارات الحملة (M07 S03): لقطة من الحملة قبل كل تعديل جوهري بعد الإطلاق،
     * مع ما تغيّر (targeting · creative · package) ومن غيّره ومتى.
     */
    public function up(): void
    {
        Schema::create('ads_campaign_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained('ads_campaigns')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('section', 20);
            $table->json('snapshot');
            $table->json('changes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['campaign_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ads_campaign_versions');
    }
};
