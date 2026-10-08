<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ملاحظات داخلية مؤرَّخة وباسم كاتبها (PDF ص 9: «داخلية — لا تُرسل لولي الأمر»).
     * الحد الأدنى لـ M02 فقط: نص · كاتب · وقت. لا مرفقات ولا تحرير لاحق.
     * عمود opportunities.notes القديم يبقى كما هو ويُعرض «ملاحظة سابقة» بلا كاتب أو وقت مخترَع.
     */
    public function up(): void
    {
        Schema::create('opportunity_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['opportunity_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_notes');
    }
};
