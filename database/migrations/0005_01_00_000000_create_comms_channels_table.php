<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * قنوات التواصل M12 — كل مؤسسة تفعّل/تعلِّق القناة مع تفضيلاتها.
     */
    public function up(): void
    {
        Schema::create('comms_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('key', 32);
            $table->string('name', 80);
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_required')->default(false);
            $table->timestamp('configured_at')->nullable();
            $table->string('adapter', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'key']);
            $table->index(['organization_id', 'is_enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comms_channels');
    }
};