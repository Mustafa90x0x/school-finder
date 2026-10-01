<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * المتابعون في ملف المؤسسة M06.
     */
    public function up(): void
    {
        Schema::create('organization_followers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('contact', 160);
            $table->string('source', 40)->default('other');
            $table->timestamp('followed_at')->useCurrent();
            $table->timestamps();

            $table->index(['organization_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_followers');
    }
};