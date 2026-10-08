<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M03 S04 — منسقو المواعيد لكل فرع: سعة المنسق المتزامنة، وقبول المواعيد الجديدة.
     * إيقاف قبول الجديد لا يلغي موعداً قائماً. عضوية الفريق نفسها في M09.
     */
    public function up(): void
    {
        Schema::create('visit_coordinators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('concurrent_capacity')->default(1);
            $table->boolean('accepting_new')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_coordinators');
    }
};
