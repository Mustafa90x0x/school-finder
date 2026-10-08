<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M03 S04 — الفترات المستثناة: يوم كامل (بلا ساعات) أو فترة داخل اليوم، بسبب مكتوب.
     * الاستثناء يمنع الحجز الجديد فيها ولا يلغي موعداً قائماً.
     */
    public function up(): void
    {
        Schema::create('visit_availability_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('starts_at', 5)->nullable();
            $table->string('ends_at', 5)->nullable();
            $table->string('reason', 120);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_availability_exceptions');
    }
};
