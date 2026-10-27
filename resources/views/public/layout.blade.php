<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'School Finder — ابحث · اكتشف · قارن · قدّم')</title>
    @vite(['resources/css/schools.css', 'resources/js/schools.js'])
</head>
<body class="font-sans antialiased min-h-screen bg-background text-ink">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:z-[70] sf-btn sf-btn-secondary">تخطَّ إلى محتوى الصفحة</a>

{{-- قائمة الموقع العلوية — نفس ترتيب التصميم: SF ثم الأقسام الخمسة ثم دخول ولي الأمر --}}
<header class="sticky top-0 z-50 bg-surface border-b border-line">
    <div class="max-w-6xl mx-auto px-4 h-16 flex items-center gap-2">
        <a href="{{ route('schools.home') }}" class="flex items-center gap-2.5 me-2 shrink-0" aria-label="School Finder — الرئيسية">
            <span class="schools-logo">SF</span>
            <span class="font-display font-bold text-[1.05rem] leading-tight hidden sm:block">School Finder</span>
        </a>

        <nav class="flex items-center gap-1 overflow-x-auto flex-1 min-w-0" aria-label="أقسام الموقع">
            <a href="{{ route('schools.search') }}" @class(['schools-nav-link', 'schools-nav-link-active' => request()->routeIs('schools.search')])>ابحث</a>
            <a href="{{ route('schools.school') }}" @class(['schools-nav-link', 'schools-nav-link-active' => request()->routeIs('schools.school')])>اكتشف</a>
            <a href="{{ route('schools.compare') }}" @class(['schools-nav-link', 'schools-nav-link-active' => request()->routeIs('schools.compare')])>المقارنة</a>
            <a href="{{ route('schools.favorites') }}" @class(['schools-nav-link', 'schools-nav-link-active' => request()->routeIs('schools.favorites')])>المفضلة</a>
            <a href="{{ route('schools.school') }}" @class(['schools-nav-link', 'schools-nav-link-active' => request()->routeIs('schools.school')])>ملف المؤسسة</a>
        </nav>

        {{-- [ قرار معلق ]: هوية ولي الأمر على المنصة — حساب دائم أم تحقق بالهاتف —
             يظهر الزر دائماً؛ ووجهته قرار مستقل لا صفحة وهمية. --}}
        <span class="sf-btn sf-btn-secondary sf-btn-sm opacity-60 shrink-0" title="قرار معلق: هوية ولي الأمر على المنصة">دخول ولي الأمر</span>
    </div>
</header>

{{-- شريط بيئة النموذج — لكل صفحة نصه الخاص (بيئة نموذج وليس أي ادعاء بوجود مدرسة) --}}
<div class="schools-demo-bar">
    <div class="max-w-6xl mx-auto px-4 py-1.5">@yield('demo_note', 'بيئة نموذج. مؤسسات وبرامج وأرقام هنا نموذجية وضُعت لهذا النموذج — لا تُنسَب إلى مدرسة قائمة، وكل قيمة تحمل نطاقها ومصدرها وحالة نشرها.')</div>
</div>

<main id="main" class="min-h-[60vh]">
    @if (config('sfpublic.available', true))
        @yield('content')
    @else
        {{-- المفتاح `sfpublic.public_org_slug` لا يشير إلى مؤسسة منشورة — الحالة الصادقة بدل بقاع كونفج شبحية --}}
        <div class="max-w-xl mx-auto px-4 py-16 text-center">
            <h1 class="text-2xl font-bold">لا مؤسسة معلنة الآن</h1>
            <p class="sf-hint mt-2">هذا الموقع يعرض نشر مؤسسة واحدة، والمؤسسة المُشار إليها غير منشورة أو نشرها مُنقص. الفِراغ هنا صدقٌ لا عُطل — ويُملأ حين تُنشر من اللوحة.</p>
            <p class="text-[0.688rem] text-muted mt-3">[ إعداد الموقع: نقطة `sfpublic.public_org_slug` لا تشير إلى مؤسسة منشورة ]</p>
        </div>
    @endif
</main>

<footer class="border-t border-line bg-surface mt-12">
    <div class="max-w-6xl mx-auto px-4 py-8 grid gap-6 md:grid-cols-3 text-sm">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="schools-logo">SF</span>
                <b class="font-display">School Finder</b>
            </div>
            <p class="mt-3 text-muted text-xs leading-relaxed">ابحث في المؤسسات التعليمية — مدارس وحضانات وأكاديميات — بالرسوم والبرامج والأماكن المنشورة، لا بالوعود.</p>
        </div>
        <div class="flex flex-col gap-1.5">
            <a href="{{ route('schools.search') }}" class="text-ink hover:underline">ابحث عن مدرسة</a>
            <a href="{{ route('schools.school') }}" class="text-ink hover:underline">ملف المؤسسة</a>
            <a href="{{ route('schools.compare') }}" class="text-ink hover:underline">المقارنة</a>
            <a href="{{ route('schools.apply') }}" class="text-ink hover:underline">تقديم</a>
        </div>
        <div class="flex flex-col gap-1.5 text-muted">
            @php($year = config('schoolfinder.brand.fullname'))
            <span>الإعدادات الواردة من لوحة المؤسسة: الرسوم والمقاعد (M05) · ملف المؤسسة (M06) · الزيارات (M03) · سياسة القبول (M11 S04)</span>
            <span>هذا الموقع واجهة عامة بلا جلسات: القراءة متاحة للجميع، وإجراءات المؤسسة عبر لوحة {{ $year }}</span>
        </div>
    </div>
    <div class="border-t border-line">
        <div class="max-w-6xl mx-auto px-4 py-3 text-xs text-muted">School Finder — الموقع العام · بيانات معلنة لا وعودًا</div>
    </div>
</footer>

@stack('scripts')
</body>
</html>
