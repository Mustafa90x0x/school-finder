<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M09 S01 (لوحة التصميم ص 53) — حالات العضوية: دعوة معلقة · نشط · معلق · ملغى.
     *
     * is_active يبقى المصدر الوحيد لـ«هل يدخل؟» (EnsureUserIsActive وTokenService يقرآنه).
     * الأعمدة هنا تفصّل غير النشط إلى «معلق» (suspended_at) أو «ملغى» (revoked_at) دون مصدر ثانٍ للحقيقة:
     *  - is_active = true                       ← نشط
     *  - is_active = false و revoked_at فارغ     ← معلق
     *  - is_active = false و revoked_at مضبوط    ← ملغى
     * «دعوة معلقة» ليست مستخدماً بعد: تعيش في team_invitations حتى تُقبل.
     * last_login_at يُكتب عند حدث تسجيل الدخول (App\Listeners\RecordLastLogin) — «آخر نشاط» لا يُخترع.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_login_at', 'suspended_at', 'revoked_at']);
        });
    }
};
