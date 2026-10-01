<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * مقابلات طلبات التقديم (M04 — تبويب المقابلة في ملف الطلب).
     */
    public function up(): void
    {
        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();

            $table->timestamp('scheduled_at');
            $table->unsignedInteger('duration_minutes')->default(30);
            $table->string('location', 120)->nullable();
            $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();

            // pending / completed / cancelled / no_show
            $table->string('result', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['application_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interviews');
    }
};