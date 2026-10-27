<?php

namespace App\Http\Controllers;

use App\Support\SchoolsPublic;
use Illuminate\View\View;

/*
 * School Finder — الموقع العام واجهة ولي الأمر (UI-أولاً).
 *
 * كل صفحة تقرأ بياناتها من config/sfpublic.php. الربط بلوحة المؤسسة عبر
 * مستودع القراءة العامة App\Support\SchoolsPublic: يبني نفس المفاتيح من
 * موديلات المنشور (M05 · M06 · M03 · M11 S04 · M07) ويَتّخذها في config
 * دَفعًا للعرض — فلا تتغيّر الصفحات نفسها، وتحتفظ بقيم كونفج محايدة أي
 * مفاتيح لم تُربط بعد.
 */
class SchoolsPagesController extends Controller
{
    /** الرئيسية: وحدة البحث + اكتشف + كيف تعمل + مواضع الإعلان + التقديم مفتوح */
    public function home(): View
    {
        SchoolsPublic::apply();

        return view('public.home');
    }

    /** نتائج البحث: فلاتر + بطاقة لكل فرع منشور + مصفوفة الضيف */
    public function search(): View
    {
        SchoolsPublic::apply();

        return view('public.search');
    }

    /** ملف المؤسسة كما يراه ولي الأمر — كل التبويبات والمصادر */
    public function school(): View
    {
        SchoolsPublic::apply();

        return view('public.school');
    }

    /** المقارنة بين فرعين من نفس النوع (فتحة للضيف، الحفظ يحتاج حسابًا) */
    public function compare(): View
    {
        SchoolsPublic::apply();

        return view('public.compare');
    }

    /** المفضلة — صفحة صفرية معلنة قبل الربط بالحسابات */
    public function favorites(): View
    {
        return view('public.favorites');
    }

    /** طلب التقديم: خمس خطوات لأحد عشر حقلًا من المنصة + حقول المؤسسة من سياسة القبول (M11 S04) */
    public function apply(): View
    {
        SchoolsPublic::apply();

        return view('public.apply');
    }

    /** حجز زيارة: الفرع/النوع، اليوم/الوقت، بيانات التواصل — من M03 */
    public function visit(): View
    {
        SchoolsPublic::apply();

        return view('public.visit');
    }

    /** متابعة حالة الطلب: ثلاثة محاور مستقلة + مستندات + أحداث */
    public function track(): View
    {
        return view('public.track');
    }

    /** محرِّك الزرّ: مصفوفة R14 + محرِّر النشر — عرض المنطق وهو يعمل (لا بيانات) */
    public function engine(): View
    {
        return view('public.engine');
    }
}
