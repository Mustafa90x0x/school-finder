<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M06 S01/S02 — الشهادات والاعتمادات تُعرض ببياناتها وإثباتاتها. verified_at يكتبه طرف التوثيق
 * المختص فقط (لا مسار له من لوحة المؤسسة): المؤسسة لا تمنح نفسها شارة «موثّق من المنصة».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('issuer', 160)->nullable();
            $table->date('expires_at')->nullable();
            $table->string('proof_url', 255)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_credentials');
    }
};
