<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * قائمة مستندات الطلب — تُشتق من سياسة القبول للفرع والصف والعام (M04 S20).
     * المستند تابع للطلب وليس كياناً مستقلاً.
     */
    public function up(): void
    {
        Schema::create('application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('name', 120);
            $table->boolean('required')->default(true);

            // missing / submitted / approved
            $table->string('status', 20)->default('missing');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['application_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_documents');
    }
};