<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M11 S04 — حقول المؤسسة الإضافية فوق حقول النموذج الأساسية الأحد عشر.
     * branch_id = null يعني «كل الفروع». الحقول الأساسية من المنصة لا تُخزَّن هنا.
     */
    public function up(): void
    {
        Schema::create('admission_form_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('kind', 20);
            $table->boolean('is_required')->default(false);
            $table->boolean('visible_to_guardian')->default(true);
            $table->string('note', 255)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_form_fields');
    }
};
