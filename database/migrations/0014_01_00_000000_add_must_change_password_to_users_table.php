<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `must_change_password` — علامة تغيير إجباري (OPEN-2).
 *
 * الكلمات الابتدائية المولَّدة لم تعد واحدة معروفة للجميع
 * (`changeme123` كانت تُعطى لكل عضو في كل مؤسسة)، فصار لكل عضو
 * كلمة فريدة. لكن التوليد وحده لا يكفي: كلمة مُسلَّمة في مُحادثة
 * أوراق تبقى كلمة مرور إلى أن يغيّرها صاحبها.
 *
 * العلامة لا تفرض شيئاً بذاتها. الفرض سياسة المؤسسة حين يقرر
 * المشرف ذلك، فتركيب المنع هنا كان سيجعل قراراً تجارياً في عمود.
 * العمود يسجّل الحالة، وواجهة الـ API تعلنها، والسياسة تُقرَأ
 * من مكان واحد لاحقاً.
 *
 * `false` افتراضياً: الموظفون الموجودة تُعامل كأنها غيّرت كلمتها،
 * فلا يُقفل حسابٌ قائم بسبب عمود جديد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')
                ->default(false)
                ->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('must_change_password');
        });
    }
};
