<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ملف العميل · نظرة عامة (لوحة التصميم ص 7): «لغة التواصل المفضلة» في بيانات ولي الأمر،
     * و«البرامج أو الخدمات محل الاهتمام» في الاهتمام. حقلان اختياريان نصّيان — لا مفردة معتمدة لهما بعد،
     * وما لم يُدخل يُعرض «غير محدد» ولا يُستنتج.
     */
    public function up(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->string('preferred_language', 40)->nullable();
            $table->string('interests', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropColumn(['preferred_language', 'interests']);
        });
    }
};
