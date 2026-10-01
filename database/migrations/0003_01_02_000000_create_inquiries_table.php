<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الاستفسارات والمحادثات (M02 S20 / M12).
     * فرصة واحدة قد تحوي عدة استفسارات؛ الاستفسار سجل واحد لا يتكرر
     * بين M02 و M12 — كلاهما يشير إلى نفس الجدول.
     */
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->enum('direction', ['in', 'out'])->default('in');
            $table->string('status', 20)->default('submitted')->index();
            $table->text('content');
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable()->index();
            $table->foreignId('parent_id')->nullable()->constrained('inquiries')->nullOnDelete();

            $table->index(['opportunity_id', 'created_at']);
            $table->index(['organization_id', 'status']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};