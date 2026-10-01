<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * سجل النشر في ملف المؤسسة M06 — «ما يُنشر لا يُحذف»: كل نشر/سحب سجل ثابت.
     */
    public function up(): void
    {
        Schema::create('organization_publish_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20)->default('published');
            $table->unsignedInteger('rev')->default(0);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['organization_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_publish_logs');
    }
};