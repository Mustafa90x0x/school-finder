<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M11 S10 — عمليات الاستيراد: رفع ← مطابقة أعمدة ← معاينة أخطاء ← اعتماد.
     * لا يُكتب أي سجل قبل الاعتماد؛ الصفوف والأخطاء تُحفظ هنا للمعاينة وتقرير الأخطاء.
     */
    public function up(): void
    {
        Schema::create('data_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('entity', 20);
            $table->string('filename', 191);
            $table->string('status', 20)->default('preview');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('rejected_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->json('headers')->nullable();
            $table->json('mapping')->nullable();
            $table->boolean('mapping_confirmed')->default(false);
            $table->json('rows')->nullable();
            $table->json('row_errors')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_imports');
    }
};
