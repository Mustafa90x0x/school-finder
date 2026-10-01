<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الحملات الإعلانية M07 — دورة الحياة بلا أرقام إسناد حتماً.
     * الحالة الواحدة من config('schoolfinder.campaigns.statuses')؛
     * الخطوات (الجمهور والقنوات) تُخزَّن بصيغ JSON.
     */
    public function up(): void
    {
        Schema::create('ads_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            $table->string('name', 160);
            $table->string('objective', 30)->default('leads')->index();
            $table->string('status', 20)->default('draft')->index();

            // الخطوة 2 — الجمهور المستهدف.
            $table->json('target_grades')->nullable();
            $table->json('target_branches')->nullable();

            // الخطوة 3 — القنوات والميزانية والجدولة.
            $table->json('channels')->nullable();
            $table->decimal('budget', 12, 2)->nullable();
            $table->string('currency', 4)->default('SAR');
            $table->date('start_at')->nullable();
            $table->date('end_at')->nullable();
            $table->unsignedInteger('goal_leads')->nullable();

            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('launched_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('sort')->default(0)->index();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'objective']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ads_campaigns');
    }
};