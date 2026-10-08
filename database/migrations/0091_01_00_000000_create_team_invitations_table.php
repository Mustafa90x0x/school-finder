<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M09 S01 — الدعوات: «الدعوة تحدد الدور والنطاق مسبقًا، ولا تمنح صلاحية قبل قبولها».
     * لا مستخدم ولا role_user قبل القبول؛ القبول يُنشئهما معاً بالدور والنطاق المحفوظين هنا.
     * الرمز يُحفظ مُجزّأ (sha256) فقط ويُعرض لمرة واحدة. expires_at فارغ = مدة الصلاحية قرار معلق.
     */
    public function up(): void
    {
        Schema::create('team_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('email', 120);
            $table->string('locale', 5)->default('ar');
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->json('branch_scope')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('status', 20)->default('pending')->index(); // pending/accepted/revoked
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('accepted_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('send_count')->default(1);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_invitations');
    }
};
