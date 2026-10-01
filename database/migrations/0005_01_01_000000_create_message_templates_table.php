<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * قوالب الرسائل M12 — قالب لكل سيناريو وقناة، يُعتمد قبل الاستخدام (M11 S01).
     */
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('scenario', 40);
            $table->string('channel', 32);
            $table->string('subject', 160)->nullable();
            $table->string('body', 1000);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_approved')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('created_by', 40)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'scenario']);
            $table->index(['organization_id', 'channel']);
            $table->index(['organization_id', 'is_approved']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_templates');
    }
};