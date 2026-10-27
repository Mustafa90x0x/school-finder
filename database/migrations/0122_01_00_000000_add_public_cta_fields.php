<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حقول النشر العام لمحرك زر التقديم (§6.2 — المرجع: «الموقع العام (مدارس سنتركس)»).
 *
 * ملكية كل حقل تتبع الشاشة المالكة في اللوحة، ومجال القيم مقفول:
 * - capacities.availability                 — M05 (سجل الفرع + العام + الصف). null = لم تُنشر.
 * - organization_programs.online_application_enabled — M06 S04. null = لم يُنشر.
 * - ads_campaigns.campaign_type             — M07 حقل استهداف مواضع الرئيسية. null = حملة مجهولة النوع (لا تُعرض).
 * المفتاحان «قائمة الانتظار» و«تاريخ فتح التسجيل» من M11 S04 إعدادات
 * (مجموعة admissions) فلا عمودان لهما هنا.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('capacities', function (Blueprint $table) {
            $table->string('availability')->nullable()->after('status')
                ->comment('حالة التوفّر المنشورة: available|limited|full|waitlist — null: لم تُنشر');
        });

        Schema::table('organization_programs', function (Blueprint $table) {
            $table->boolean('online_application_enabled')->nullable()->after('admission_status')
                ->comment('التقديم الإلكتروني: true مُمكَّن، false معطّل — null: لم يُنشر');
        });

        Schema::table('ads_campaigns', function (Blueprint $table) {
            $table->string('campaign_type')->nullable()->after('objective')
                ->comment('نوع حملة الرئيسية: admissions|open_day|featured_institution|new_program — null: لا نوع منشور');
        });
    }

    public function down(): void
    {
        Schema::table('capacities', fn (Blueprint $table) => $table->dropColumn('availability'));
        Schema::table('organization_programs', fn (Blueprint $table) => $table->dropColumn('online_application_enabled'));
        Schema::table('ads_campaigns', fn (Blueprint $table) => $table->dropColumn('campaign_type'));
    }
};
