<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * رموز الواجهة البرمجية (API) — طبقة النقل الجديدة /api/v1.
     *
     * رمز أصلي (token) لا يُخزَّن أبداً: يُخزَّن بصمته (SHA-256) فقط،
     * ما يجعل تسريب قاعدة البيانات غير كافٍ لانتحال هوية مستخدم.
     * كل رمز مربوط بجلسة (refresh) حتى التمديد يدوّر الرمز ولا يُبقي أي رمز يتيم.
     */
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // بصمة الرمز (hex) — فريدة، وتُفهرس للاستدلال السريع.
            $table->string('token_hash', 64)->unique();

            // معرّف عشوائي يُعاد للعميل مع الرمز، ويسمح بإعادة إصدار رمز لنفس الجلسة.
            $table->uuid('uuid')->unique();

            // اسم الجلسة/الجهاز الذي طُلب منه الرمز.
            $table->string('name')->nullable();
            $table->string('device_name')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            // تدوير الرمز: كل رمز يتورث.session_id ثابت يربط أبجداد الرموز.
            $table->uuid('session_uuid')->index();

            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 40)->nullable();

            $table->timestamps();

            $table->index(['user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
