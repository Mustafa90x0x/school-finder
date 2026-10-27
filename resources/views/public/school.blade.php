@extends('public.layout')
@section('title', config('sfpublic.org.name_ar').' — '.config('sfpublic.default_branch.name'))
@section('demo_note', 'واجهة ولي الأمر — معاينة المسودة. ما تراه هو ما تعرضه معاينة M06 S07: الصفحة كما يراها ولي الأمر حسب اللغة والفرع. والمنشور فعليًا هو الإصدار 7؛ وفي اللوحة 5 تغييرات لم تُنشر (الوصف المختصر · 3 صور · وصف KG2) فهي ظاهرة هنا ولا يراها الزائر بعد. وكل رقم من مالكه: المصروفات والمقاعد من M05، ومواعيد الزيارة من M03، وحالة زر التقديم من M06 S11 — تُقرأ لحظة العرض من موديول المالك.')

@section('content')
<div class="max-w-6xl mx-auto px-4 py-5">

    {{-- مسار التنقل --}}
    <nav class="text-xs text-muted flex items-center gap-1.5 flex-wrap" aria-label="المسار">
        <a href="{{ route('schools.home') }}" class="hover:underline">الرئيسية</a> <span>›</span>
        <a href="{{ route('schools.search') }}" class="hover:underline">ابحث</a> <span>›</span>
        <a href="{{ route('schools.search') }}" class="hover:underline">مدارس</a> <span>›</span>
                <a href="{{ route('schools.school') }}" class="hover:underline">{{ config('sfpublic.org.name_ar') }}</a> <span>›</span>
                <span class="text-ink">{{ config('sfpublic.default_branch.name') }}</span>
    </nav>

    {{-- صورة الغلاف — من الوسائط المنشورة · الوصف البديل مكتوب --}}
    <div class="schools-neutral schools-media-tile h-36 mt-4 relative" aria-hidden="true">
        <span class="absolute top-2 start-2 sf-badge badge-gray">صورة الغلاف — منشورة · الوصف البديل مكتوب</span>
    </div>

    {{-- رأس الملف: الشعار والاسم والشارات والتقييم والإجراءات --}}
    <header class="mt-4 flex flex-col gap-2">
        <div class="flex items-start gap-4">
                        <span class="schools-logo text-3xl w-16 h-16 rounded-2xl shrink-0" aria-hidden="true">{{ config('sfpublic.org.initial') }}</span>
            <div class="min-w-0">
                <div class="flex items-center gap-1.75 flex-wrap">
                                        @foreach (config('sfpublic.org.badges') as $badge)
                                            <span class="sf-badge badge-primary">{{ $badge }}</span>
                                        @endforeach
                    <span class="sf-badge badge-amber">{{ config('sfpublic.org.verified_badge') }} — التوثيق بيد المنصّة لا المؤسسة</span>
                </div>
                                <h1 class="text-2xl font-bold mt-1.5">{{ config('sfpublic.org.name_ar') }}@if (config('sfpublic.org.name_en')) <span class="bidi-ltr text-muted text-lg font-normal" dir="ltr">{{ config('sfpublic.org.name_en') }}</span>@endif</h1>
                                <p class="text-muted text-xs mt-0.5">{{ config('sfpublic.org.location') }} · {{ count(config('sfpublic.branch_names')) }} فرعًا · {{ collect(config('sfpublic.at_a_glance'))->firstWhere('label', 'المراحل')['value'] ?? '' }}</p>
                                <p class="text-muted mt-0.5">{{ config('sfpublic.org.tagline') ?: '[ لا نُبذة منشورة بعد ]' }}</p>
                <div class="text-xs text-muted mt-1 flex items-center gap-1.5 flex-wrap">
                                        <span>{{ config('sfpublic.org.location') }} — {{ config('sfpublic.default_branch.name') }}</span>
                    <span class="px-1">·</span>
                    <x-schools::rating :scope="'نطاقها المؤسسة لا الفرع'" />
                </div>
            </div>
            {{-- الإجراءات المشتركة — أفعال لا تتغيّر باختلاف النوع (§6) --}}
            <div class="ms-auto flex flex-col md:flex-row gap-1.5 shrink-0">
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm">{{ config('sfpublic.org.follow_label') }}</button>
                <a href="{{ route('schools.apply') }}" class="sf-btn sf-btn-primary sf-btn-sm">ابدأ التقديم</a>
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm">احفظ — يحتاج حسابًا</button>
                <a href="{{ route('schools.compare') }}" class="sf-btn sf-btn-secondary sf-btn-sm">قارن</a>
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm">شارك</button>
            </div>
        </div>

        {{-- «ابدأ التقديم» يفتح النموذج لصفٍّ بعينه، فاختيار البرنامج والصف يسبقه. و«احجز زيارة» و«أرسل استفسارًا»
             يُنشئان فرصةً في اللوحة مصدرها «ملف المؤسسة» — ثلاثة أبواب إلى سجلٍّ واحد لا ثلاثة سجلات. --}}
                <p class="text-sm mt-1">@if (config('sfpublic.default_branch.admission_open'))<span class="sf-badge badge-green"><span class="sf-dot"></span> التقديم مفتوح في {{ config('sfpublic.default_branch.name') }}</span>@else<span class="sf-badge badge-amber">التقديم مغلق في {{ config('sfpublic.default_branch.name') }}</span>@endif · {{ config('sfpublic.default_branch.admission_period') }} · <b>[ لا تاريخ إغلاق منشورًا — لا يُحسَب المتبقّي من الأيام ]</b></p>

        {{-- الوسائط: جولة افتراضية (أصل منشور) — والثابتة بديل محايد لا يوحي بصورة حقيقية --}}
        <div class="grid sm:grid-cols-2 gap-3 mt-2">
            <div class="sf-card overflow-hidden">
                <div class="schools-neutral schools-media-tile h-40 border-0 rounded-none" aria-hidden="true">
                    <div class="absolute inset-0 flex items-center justify-center">
                        <span class="sf-badge badge-gray">لا أصل جولة افتراضية — والوسائط للفرع: لا صور منشورة (M06 S07)</span>
                    </div>
                </div>
            </div>
            <div class="sf-card overflow-hidden">
                <div class="schools-neutral schools-media-tile h-40 border-0 rounded-none" aria-hidden="true">
                    <div class="absolute inset-0 flex items-center justify-center">
                        <span class="sf-badge badge-gray">لا صور منشورة — بديل محايد لا يوحي بأنه صورة حقيقية</span>
                    </div>
                </div>
            </div>
        </div>
<p class="sf-hint">لا صور منشورة لهذا الفرع، ولا أصل جولةٍ افتراضية في النموذج — «فيديو تعريفي» حالته مسودة فليس جولةً ولو نُشر. والبديل محايد لا يوحي بأنه صورة حقيقية.</p>
    </header>

    {{-- مبدّل الفرع: فرعان لا نسخ مكررة — اختيار الفرع يبدّل الصفحة كلها (M06 S03) --}}
    <section class="grid grid-cols-2 max-w-md gap-2 mt-5" aria-label="الفرع">
        <button type="button" class="sf-card p-3 text-start border-2 border-ink">
            <span class="block text-[0.688rem] text-muted">الفرع</span>
                        <b class="font-display">{{ config('sfpublic.default_branch.name') }}</b>
        </button>
        <button type="button" class="sf-card p-3 text-start hover:border-primary-300">
            <span class="sr-only">الفرع</span>
                        <b class="font-display">{{ config('sfpublic.other_branch.name') }}</b>
            <span class="block text-[0.688rem] text-muted mt-0.5">
                                {{ config('sfpublic.other_branch.location') }} · {{ config('sfpublic.other_branch.class_capacity') }} · فترة ال{{ config('sfpublic.other_branch.admission_period') }}
                — مرافق ينفرد بها كلٌّ منهما، وسيُحدَّث الطلب لخيارات التقديم حين تختاره
            </span>
        </button>
    </section>

    {{-- شريط حالة التقديم (M06 S11 · M11 S04) --}}
    <section class="sf-card p-4 mt-4 flex flex-col gap-3" style="border-color: #E5DBE2;">
        {{-- شريط علوي: باستخدام الشارة الخضراء لا تُخمّن --}}
        <div class="flex items-center gap-2 flex-wrap">
                        @if (config('sfpublic.default_branch.admission_open'))<span class="sf-badge badge-green"><span class="sf-dot"></span> التقديم مفتوح</span>@else<span class="sf-badge badge-amber">التقديم مغلق</span>@endif
                        <span class="text-sm font-medium">فترة التقديم {{ config('sfpublic.default_branch.admission_period') }}</span>
            <span class="px-1 text-muted">·</span>
            <span class="text-sm">سياسة القبول (M11 S04) — مُحدَّثة</span>
            <span class="px-1 text-muted">·</span>
                        <span class="text-sm text-muted">سياق الالتحاق: العام {{ config('sfpublic.academic_year_label') }} — الصف لم يُحدَّد بعد</span>
        </div>
        @php($grades = config('sfpublic.grades'))
        <div x-data="{ grade: null }">
            <div class="flex flex-wrap gap-1.5" role="radiogroup" aria-label="اختر الصف">
                @foreach ($grades as $g)
                    <button type="button" class="schools-grade-chip" :class="grade === '{{ $g }}' && 'is-on'" @click="grade = '{{ $g }}'">{{ $g }}</button>
                @endforeach
            </div>
            <span class="sf-hint block mt-1.5" x-show="!grade">حدّد الصف لمعرفة خيارات التقديم — خيارات التقديم تختلف بالفرع والعام والصف، ولا يبدأ طلبٌ قبل اكتمال السياق (R14-3)</span>
            <span class="sf-hint block mt-1.5" x-show="grade" x-cloak>
                                التقديم ليس قبولًا، وإرسالُ الطلب ليس ضمانًا للمقعد. الصف معروض في هذا الفرع، وسياسة القبول معلنة، والمقاعد المتبقّية رقم منشور — فالزرّ يظهر مستمدًّا من الحقول المنشورة لحظة العرض (§6).
            </span>
            <div class="flex flex-wrap gap-2 mt-3">
                {{-- الزرّ الناتج من محرّك الحالة والسياق (§6.2): الحالة الآن R14-3 قبل اختيار الصف --}}
                <button type="button" class="sf-btn sf-btn-primary sf-btn-lg" :disabled="!grade" x-text="grade ? 'قدّم الآن' : 'حدّد الصف لمعرفة خيارات التقديم'"></button>
                <a href="{{ route('schools.visit') }}" class="sf-btn sf-btn-secondary sf-btn-lg">احجز زيارة</a>
                <a href="{{ route('schools.apply') }}" class="sf-btn sf-btn-secondary sf-btn-lg">أرسل استفسارًا</a>
            </div>
        </div>
    </section>

    {{-- تبويبات الملف — تتغيّر مفرداتها بالدينامي بوصف §5.2: في الحضانات «البرامج والفئات العمرية» وفي الأكاديميات «البرامج والدورات»، وتومض في حالة «التسجيل» بدل «القبول» --}}
    <nav class="mt-6 sticky top-16 bg-surface border-b border-line z-20" aria-label="تبويبات الملف">
        <div class="flex gap-1 overflow-x-auto py-1">
            @foreach ([
                ['t' => 'نظرة عامة', 'href' => '#overview'],
                ['t' => 'المناهج', 'href' => '#curriculum'],
                ['t' => 'الأنشطة', 'href' => '#activities'],
                ['t' => 'المقاعد والرسوم', 'href' => '#seats-fees'],
                ['t' => 'المرافق', 'href' => '#facilities'],
                ['t' => 'القبول', 'href' => '#admission'],
                ['t' => 'التقييمات', 'href' => '#reviews'],
                ['t' => 'الأسئلة الشائعة', 'href' => '#faq'],
            ] as $tab)
                <a href="{{ $tab['href'] }}" class="schools-subtab whitespace-nowrap">{{ $tab['t'] }}</a>
            @endforeach
        </div>
    </nav>

    {{-- =====================  نظرة عامة  ===================== --}}
    <section id="overview" class="pt-8">
        {{-- المدرسة في لمحة: ستّة حقائق من مصادرها المعلنة --}}
        <h2 class="text-xl font-bold">المدرسة في لمحة</h2>
        <p class="sf-hint mt-0.5">ستّة حقائق من مصادرها المعلنة. واليوم الدراسي ليس منشورًا في اللوحة — وما يُعرض عنده مواعيد مكتب القبول، وهما شيئان.</p>
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 mt-3">
            @foreach (config('sfpublic.at_a_glance') as $fact)
                <div class="schools-fact">
                    <dt>{{ $fact['label'] }}</dt>
                    <dd>{{ $fact['value'] }}</dd>
                    @if (isset($fact['sub']) && is_string($fact['sub']))
                        <dd class="text-xs text-muted font-normal">{{ $fact['sub'] }}</dd>
                    @endif
                </div>
            @endforeach
        </dl>
    </section>

    {{-- نبذة وفلسفة التعلّم — من البيانات الأساسية M06 S02 --}}
    <section class="mt-8">
        <h2 class="text-xl font-bold">نبذة وفلسفة التعلّم</h2>
        <p class="schools-src">البيانات الأساسية — M06 S02</p>
        <div class="sf-card p-4 mt-3 flex flex-col gap-3 text-sm leading-relaxed">
                        <p>{{ config('sfpublic.org.about_intro') ?: '[ لا وصف منشور بعد ]' }}</p>
            <div><b>الرؤية:</b> أن يخرج من سنتركس طالبٌ يقرأ بلغتين ويفكّر بواحدة — هي لغته.</div>
            <div><b>فلسفة التعلّم:</b> [لم تُنشر بعد — موديل الإعلان العمومي لا يحمل فلسفة التعلم بعد]</div>
        </div>
        <h3 class="text-lg font-bold mt-5">ما الذي يميّز تجربة التعلّم؟</h3>
        <p class="sf-hint mt-0.5">ثلاثة، ولكلٍّ منها دليل من بيان منشور:</p>
        <ul class="mt-2 flex flex-col gap-2 list-none p-0 m-0 text-sm">
            <li class="sf-card p-3.5">
                                <b>صفوف صغيرة.</b> [ عدد الطلاب لكل معلّم — غير منشور بعد ]
                                <span class="block mt-1 text-muted text-xs">الدليل: [ لا موديل معلّمين في اللوحة ]</span>
            </li>
            <li class="sf-card p-3.5">
                                <b>لغات التدريس.</b> {{ collect(config('sfpublic.at_a_glance'))->firstWhere('label', 'لغات التدريس')['value'] ?? '[ غير منشور ]' }}.
                                <span class="block mt-1 text-muted text-xs">الدليل: لغات البرامج المعلنة — M06 S04.</span>
            </li>
            <li class="sf-card p-3.5">
                <b>فرعان لا نسخة مكرّرة.</b> الصفوف والمصروفات والمرافق وفترة التقديم تختلف بين الفرعين، فاختيار الفرع يبدّل الصفحة كلها.
                                <span class="block mt-1 text-muted text-xs">الدليل: {{ config('sfpublic.default_branch.name') }} {{ config('sfpublic.default_branch.class_capacity') }} و{{ config('sfpublic.other_branch.name') }} {{ config('sfpublic.other_branch.class_capacity') }} · ومرافق ينفرد بها كلٌّ منهما.</span>
            </li>
        </ul>
        {{-- كيف يبدو يوم الطالب؟ وصف اليوم يحتاج بداية اليوم الدراسي ونهايته وتوزيع الحصص، وليس
             شيئًا من ذلك منشورًا فلا جدول يُرسَم ولا قصة طالب تُختلق --}}
        <div class="sf-card p-4 mt-4 border-dashed" style="border-style: dashed;">
            <b class="text-sm">كيف يبدو يوم الطالب؟</b>
            <p class="text-sm text-muted mt-1 leading-relaxed">لا يمكن وصفُ يوم الطالب من المنشور. وصف اليوم يحتاج بدايةَ اليوم الدراسي ونهايته وتوزيع الحصص، وليس شيء من ذلك منشورًا — فلا جدول يُرسَم ولا قصة طالب تُختلَق.</p>
        </div>
    </section>

    {{-- الرعاية ودعم الطلاب — سبعة أوجه بلا شاشة مالكة في اللوحة بعد --}}
    <section class="mt-8">
        <h2 class="text-xl font-bold">الرعاية ودعم الطلاب</h2>
        <p class="sf-hint mt-0.5">سبعة أوجه يسأل عنها الأسرة، ولا شاشة مالكة في اللوحة تُنشر بعد — لكلٍّ منها شروط مثلٍ ورسومها إن وُجدت. ووجود خدمة دعم حين تُنشر لا يساوي قبول كل الحالات.</p>
        <div class="grid gap-2 sm:grid-cols-2 mt-3">
            @foreach (config('sfpublic.care') as $care)
                <div class="schools-care-row">
                    <span class="text-sm font-medium">{{ $care }}</span>
                    <span class="schools-blank">غير منشور</span>
                </div>
            @endforeach
        </div>
    </section>

    {{-- الإنجازات والنتائج والاعتمادات --}}
    <section class="mt-8">
        <h2 class="text-xl font-bold">الإنجازات والنتائج والاعتمادات</h2>
        <p class="sf-hint mt-0.5">جهةُ الاعتماد · جهةٌ رسمية للنتائج — والأول ببدليله، ولا يُحوَّل أحدُها إلى الآخر.</p>
        <div class="sf-card overflow-hidden mt-3">
            <table class="sf-table">
                <thead>
                    <tr><th>الجهة</th><th>النوع</th><th>النطاق</th><th>الدليل</th><th>الحالة</th></tr>
                </thead>
                <tbody>
                    @foreach (config('sfpublic.accreditations') as $acc)
                        <tr>
                            <td class="font-medium">{{ $acc['entity'] }}</td>
                            <td>{{ $acc['kind'] }}</td>
                            <td>{{ $acc['range'] }}</td>
                            <td><span class="schools-blank">{{ $acc['evidence'] }}</span></td>
                            <td><span class="sf-badge badge-amber">{{ $acc['status'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="sf-hint mt-2">بلا دليل مرفوع فلا شارة «سارٍ» بلا دليل ساري الصلاحية — وهذا ترخيص لا يُحوِّل أحدُهما إلى الآخر، ولا اعتماد منهج دولي في النموذج.</p>
        <div class="sf-card p-4 mt-3 flex flex-col gap-2 text-sm">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <b>نتائج الاختبارات</b>
                <span class="schools-blank">غير منشورة</span>
            </div>
            <p class="text-muted text-xs leading-relaxed">نتائج الاختبارات تُصدرها جهة رسمية، ولا تنشرها المدرسة عن نفسها.</p>
            <div class="schools-divider pt-3 flex items-center justify-between gap-2 flex-wrap">
                <b>نسبة التخرّج ووجهات الخرّيجين</b>
                <span class="sf-badge badge-gray">لا ينطبق</span>
            </div>
                        <p class="text-muted text-xs leading-relaxed">المراحل المعلنة (M06 S04): {{ collect(config('sfpublic.at_a_glance'))->firstWhere('label', 'المراحل')['value'] ?? '' }} — ما فوقها لا صفّ معلن، فلا دفعة تخرّج منشورة.</p>
        </div>
    </section>

    {{-- =====================  المناهج — البرامج والصفوف (M06 S04)  ===================== --}}
    <section id="curriculum" class="pt-8">
        <h2 class="text-xl font-bold">المناهج — البرامج والصفوف ({{ count(config('sfpublic.programs')) }})</h2>
        <p class="sf-hint mt-0.5">حالة زر التقديم لكل برنامج ناتجُ ثلاثة شروط، لا إعدادٌ في هذه الصفحة. وصفُ برنامج لا يعني قبول طلبات فيه.</p>
        <div class="grid gap-3 md:grid-cols-3 mt-3">
            @foreach (config('sfpublic.programs') as $p)
                <article class="sf-card p-4 flex flex-col gap-2">
                    <div>
                        <b class="font-display">{{ $p['title'] }}</b>
                        <div class="text-xs text-muted mt-0.5">{{ $p['grades'] }} · المنهج {{ $p['curriculum'] }} · {{ $p['languages'] }}</div>
                    </div>
                    <div class="text-xs flex flex-col gap-1.5">
                        <span>المصروفات السنوية <b>{{ $p['fee'] }}</b> · <b>{{ $p['seats'] }}</b></span>
                        @if (str_starts_with($p['period'], '['))
                            <span>{{ $p['period'] }}</span>
                        @else
                            <span>فترة التقديم: <b>{{ $p['period'] }}</b></span>
                        @endif
                        <span>حالة التقديم: <b>{{ $p['status'] }}</b></span>
                    </div>
                    <div class="schools-divider pt-2">
                        @if (($p['status'] ?? '') === 'التقديم مفتوح')
                        <a href="{{ route('schools.apply') }}" class="sf-btn sf-btn-primary sf-btn-sm w-full">قدّم لهذا البرنامج</a>
                        @else
                        <span class="sf-btn sf-btn-secondary sf-btn-sm w-full">التقديم غير مفتوح لهذا البرنامج — بيانُ حالته أعلاه</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        <p class="sf-hint mt-2">«ابدأ التقديم» في الرأس يفتح النموذج لصفٍّ بعينه، فاختيار البرنامج والصف يسبقه — وصفُ برنامج لا يعني قبول طلبات فيه.</p>
    </section>

    {{-- =====================  الأنشطة (المرافق/الخدمات M06 S05)  ===================== --}}
    <section id="activities" class="pt-8">
        <h2 class="text-xl font-bold">الأنشطة</h2>
        <p class="sf-hint mt-0.5">الأنشطة بعد اليوم الدراسي خدمة منشورة لهذا الفرع (M06 S05) — تفاصيلُها من «المرافق والخدمات»، ولا يُعرض هنا شيء بخلاف المنشور.</p>
        <div class="sf-card p-4 mt-3 flex flex-col gap-1.5 text-sm">
            <div class="flex items-center justify-between gap-2 flex-wrap"><b>الأنشطة بعد اليوم الدراسي</b> <span class="sf-badge badge-green"><span class="sf-dot"></span> متاح</span></div>
            <p class="text-muted text-xs">خدمة منشورة — شكلها ومواعيدها ورسومها تُعرض بعد نشرها من «المرافق والخدمات» (M06 S05).</p>
        </div>
    </section>

    {{-- =====================  المقاعد والرسوم  ===================== --}}
    <section id="seats-fees" class="pt-8">
        <h2 class="text-xl font-bold">المصروفات والرسوم (11)</h2>
        <p class="sf-hint mt-0.5">من دليل الرسوم M05 · الإصدار المعتمد وحده يُنشر، والمقاعد المتبقّية رقم منشور تُعرض بوصفه رقمًا (لا حالة توفّر)</p>

        <div class="sf-card p-4 mt-3 flex flex-col gap-3">
            <b class="sf-card-title">{{ config('sfpublic.fee_version') }}</b>

            {{-- البنود العامة (دليل الرسوم M05 S03) --}}
            <span class="text-sm font-semibold">البنود العامة</span>
            <div class="overflow-x-auto">
                <table class="sf-table min-w-[40rem]">
                    <thead>
                        <tr><th>البند</th><th>المبلغ</th><th>الدورية</th><th>الإلزام</th><th>النطاق</th></tr>
                    </thead>
                    <tbody>
                        @foreach (config('sfpublic.general_fees') as $f)
                            <tr>
                                <td class="font-medium">{{ $f['name'] }}</td>
                                <td>{{ $f['amount'] }}</td>
                                <td>{{ $f['cycle'] }}</td>
                                <td>{{ $f['mandatory'] }}</td>
                                <td class="text-muted">{{ $f['range'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <p class="sf-hint">المقاعد تُقرأ لحظة العرض من مصفوفة المقاعد، والطلب يحفظ الإصدار المالي الساري على فرعه وصفه عند الإرسال — لا أحدث بند. فتعديل الدليل لاحقًا لا يغيّر عرضًا سابقًا بصمت.</p>
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm shrink-0">اعرض المصروفات لكل صف</button>
            </div>
            <p class="sf-hint">[ التحصيل الإلكتروني قرار تنفيذ مستقل، فلا يُفترَض سدادٌ أونلاين من هذه الصفحة ]</p>
        </div>

        {{-- الخصومات المعتمدة — تُعرض القواعد المعتمدة وحدها --}}
        <div class="sf-card p-4 mt-3 flex flex-col gap-3">
            <b class="sf-card-title">الخصومات المعتمدة</b>
            <div class="overflow-x-auto">
                <table class="sf-table min-w-[36rem]">
                    <thead>
                        <tr><th>الخصم</th><th>المقدار</th><th>الشروط</th></tr>
                    </thead>
                    <tbody>
                        @foreach (config('sfpublic.discounts') as $d)
                            <tr>
                                <td class="font-medium">{{ $d['value'] }}</td>
                                <td>{{ $d['name'] }}</td>
                                <td class="text-muted">{{ $d['cond'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="sf-hint">تُعرض القواعد المعتمدة وحدها. ما زال مسودةً في اللوحة لا يظهر هنا، فلا تُبنى توقعات أسرة على قاعدة لم تُعتمد.</p>
        </div>

        {{-- المقاعد المتبقية في السعة المحدَّثة (M05) — رقم منشور، وحالة التوفّر حقل منشور بمجال مقفول لم تُنشر قيمته فشارتها تُخفى لا تُخمَّن --}}
        <div class="sf-card p-4 mt-3" style="border-color: #E5DBE2;">
            <b class="sf-card-title">مقاعد الفرع من السعة المحدَّثة (M05)</b>
            <dl class="grid gap-2 sm:grid-cols-3 mt-2 text-sm">
                                <div><dt class="text-muted text-xs">{{ config('sfpublic.default_branch.name') }} — المتبقّي</dt><dd class="font-semibold">{{ config('sfpublic.default_branch.remaining_seats') }} من {{ config('sfpublic.default_branch.total_seats') }} مقعدًا</dd></div>
                                <div><dt class="text-muted text-xs">{{ config('sfpublic.other_branch.name') }} — المتبقّي</dt><dd class="font-semibold">{{ config('sfpublic.other_branch.remaining_seats') }} من {{ config('sfpublic.other_branch.total_seats') }} مقعدًا</dd></div>
                <div><dt class="text-muted text-xs">حالة التوفّر المنشورة</dt><dd class="font-semibold"><span class="schools-blank">لم تُنشر</span></dd></div>
            </dl>
            <p class="sf-hint mt-2">المقاعد المتبقّية رقم منشور فتُعرض بوصفه رقمًا، ولا شارة أماكن تُشتق منه (§4) — الحالة حقل منشور منفصل وشارتها تُخفى حين لا قيمة.</p>
        </div>
    </section>

    {{-- =====================  المرافق والخدمات (M06 S05)  ===================== --}}
    <section id="facilities" class="pt-8">
        <h2 class="text-xl font-bold">المرافق والخدمات ({{ count(config('sfpublic.facilities')) }})</h2>
                <p class="sf-hint mt-0.5">{{ count(config('sfpublic.facilities')) }} عنصرًا متاحًا في {{ config('sfpublic.default_branch.name') }} · وعناصر الفرع وحدها تُعرض — تحديدُ النطاق يمنع أن يرى ولي أمر مرفقًا غير موجود في الفرع الذي يتصفحه.</p>
        <div class="grid gap-2 sm:grid-cols-2 mt-3">
            @foreach (config('sfpublic.facilities') as $f)
                <div class="schools-care-row bg-surface">
                    <span class="text-sm font-medium">{{ $f['name'] }}</span>
                    <span class="text-xs text-muted">{{ $f['kind'] }} · <span class="sf-badge {{ str_contains($f['state'], 'حسب') ? 'badge-blue' : 'badge-green' }}"><span class="sf-dot"></span> {{ $f['state'] }}</span></span>
                </div>
            @endforeach
        </div>
        <p class="sf-hint mt-2">عدم إتاحة خدمة لا يجعلها نقصًا — الجولة الافتراضية غير متاحة فلا تظهر أصلًا. والوسائط المنشورة وحدها تظهر في الملف (M06 S07).</p>
        <p class="schools-src">ملف المؤسسة · المرافق والخدمات — M06 S05 · بنطاقٍ لكل عنصر، وصفحة الفرع تشير إليها ولا تحتفظ بقائمة ثانية — فلا يظهر مرفقٌ هنا باسمين.</p>
    </section>

    {{-- =====================  الصور والفيديو (M06 S07)  ===================== --}}
    <section id="media" class="pt-8">
        <h2 class="text-xl font-bold">الصور والفيديو ({{ count(config('sfpublic.media')) }})</h2>
        <p class="sf-hint mt-0.5">الترتيب هنا هو ترتيب العرض، وصورة الغلاف أولها — ودخولُ الترتيب من شاشة الوسائط.</p>
        <div class="grid gap-3 sm:grid-cols-3 mt-3">
            @foreach (config('sfpublic.media') as $m)
                <figure class="sf-card overflow-hidden {{ str_starts_with($m['tag'], 'مسودة') ? 'border-dashed' : '' }}">
                    <div class="schools-neutral schools-media-tile h-32 border-0 rounded-none relative" aria-hidden="true">
                        <span class="absolute top-2 start-2 sf-badge badge-gray">{{ $m['title'] }}</span>
                        @if (str_starts_with($m['tag'], 'مسودة'))
                            <span class="absolute bottom-2 start-2 sf-badge badge-amber">{{ $m['tag'] }}</span>
                        @endif
                    </div>
                    <figcaption class="p-2.5 text-[0.688rem] flex items-center justify-between gap-2 flex-wrap">
                        <span class="sf-badge {{ str_starts_with($m['tag'], 'منشورة') ? 'badge-green' : 'badge-amber' }}">{{ $m['tag'] }}</span>
                        <span class="text-muted">{{ $m['alt'] }}</span>
                    </figcaption>
                </figure>
            @endforeach
        </div>
        <p class="sf-hint mt-2">ستة عناصر، أربعة منها بوصف بديل مكتوب واثنان ناقصان — والوصف البديل يخدم قارئ الشاشة ونتائج البحث. وثلاثة من هذه العناصر ما زالت مسودةً في اللوحة، فتظهر في هذه المعاينة ولا يراها الزائر قبل النشر.</p>
    </section>

    {{-- =====================  زيارة المدرسة (M03 · M06 S03)  ===================== --}}
    <section id="visit" class="pt-8">
        <h2 class="text-xl font-bold">زيارة المدرسة</h2>
        <p class="sf-hint mt-0.5">من تقويم الزيارات M03 · ومن صفحة الفرع M06 S03</p>
        <div class="grid gap-3 lg:grid-cols-2 mt-3 items-start">
            <div class="sf-card p-4 flex flex-col gap-2">
                <dl class="grid gap-2 sm:grid-cols-2 text-sm">
                    <div class="schools-fact"><dt>نوعا الموعد</dt><dd>{{ implode(' · ', config('sfpublic.visit.types')) }}</dd></div>
                    <div class="schools-fact"><dt>مدة الموعد</dt><dd>{{ config('sfpublic.visit.duration') }}</dd></div>
                    <div class="schools-fact"><dt>أقصى حجز مسبق</dt><dd>{{ config('sfpublic.visit.max_notice') }}</dd></div>
                    <div class="schools-fact"><dt>مواعيد الاستقبال</dt><dd>{{ config('sfpublic.branches')[config('sfpublic.branch_default')]['reception'] }}</dd></div>
                </dl>
                <div class="flex items-center gap-2 mt-1 flex-wrap">
                    <a href="{{ route('schools.visit') }}" class="sf-btn sf-btn-primary">احجز زيارة</a>
                    <a href="{{ route('schools.visit') }}" class="sf-btn sf-btn-secondary sf-btn-sm">اختر موعدًا</a>
                </div>
                <p class="sf-hint">المواعيد المتاحة تُقرأ من تقويم الزيارات لحظة العرض، ولا يضيف هذا السطح قاعدةً ولا يخترع موعدًا. وإيقاف الحجز لفرعٍ حالةٌ معلنة تظهر بسببها، لا سعةٌ صفر تبدو خطأ ضبط.</p>
            </div>
            <div class="sf-card overflow-hidden">
                <div class="schools-neutral schools-media-tile h-44 border-0 rounded-none relative">
                    <div class="absolute inset-0 opacity-50" style="background-image:
                      linear-gradient(0deg, transparent 24%, #E5E0D5 25%, #E5E0D5 26%, transparent 27%, transparent 50%, #E5E0D5 51%, #E5E0D5 52%, transparent 53%),
                      linear-gradient(90deg, transparent 24%, #E5E0D5 25%, #E5E0D5 26%, transparent 27%);" aria-hidden="true"></div>
                    <span class="absolute top-2 start-2 sf-badge badge-gray">خريطة فرع مدينة نصر — تقريبية</span>
                </div>
            </div>
        </div>
    </section>

    {{-- =====================  القبول  ===================== --}}
    <section id="admission" class="pt-8">
        <h2 class="text-xl font-bold">القبول</h2>
        <p class="sf-hint mt-0.5">ثلاثة شروط من ثلاث شاشات ليصير التقديم مفتوحًا — وحالة اللوحة الساكنة حقيقة النموذج، و«محرِّر النشر» يُري المنطق وهو يعمل ولا تُحسَب بيانات.</p>

        {{-- سياسة القبول — نصها وحقولها من منشور M06/M11 S04 --}}
        <div class="sf-card p-4 mt-3 max-w-2xl flex flex-col gap-2">
            <b class="sf-card-title">سياسة القبول (M11 S04)</b>
            <p class="text-sm text-ink leading-relaxed">{{ config('sfpublic.admission.policy') }}</p>
            <div class="grid gap-2 sm:grid-cols-2 text-xs">
                @foreach (config('sfpublic.admission.form_fields') as $f)
                    <div class="p-3 rounded-xl border border-line bg-[#FAF8F4]">
                        <b class="text-ink">{{ $f['name'] }}</b>
                        <span class="sf-pill">{{ $f['kind'] }}</span>
                        <span class="sf-pill {{ $f['required'] ? 'sf-pill-required' : '' }}">{{ $f['required'] ? 'إلزامي' : 'اختياري' }}</span>
                        <div class="text-muted mt-1">{{ $f['scope'] }}@if ($f['note']) · {{ $f['note'] }} @endif</div>
                    </div>
                @endforeach
            </div>
            @if (count(config('sfpublic.admission.form_fields')) === 0)
                <p class="sf-hint">[ لا حقول نموذج مرئية لولي الأمر معلنة بعد ]</p>
            @endif
            <p class="sf-hint">حقول نموذج التقديم المرئية لولي الأمر من M11 S04، ومكانها في الطلب «أسئلة المؤسسة» · {{ config('sfpublic.admission.waitlist') ? config('sfpublic.admission.waitlist') : '[ قائمة الانتظار: إعداد لم يُعتمد بعد ]' }}@if (config('sfpublic.admission.registration_open_at')) · التسجيل يبدأ {{ config('sfpublic.admission.registration_open_at') }} @endif</p>
        </div>
        {{-- استفسار بلا حساب (§6.1) — لا رقم طلب ولا بيان طفل هنا --}}
        <div class="sf-card p-4 mt-3 max-w-lg">
            <b class="sf-card-title">استفسار بلا حساب</b>
            <div class="mt-2 flex flex-col gap-2">
                <input type="text" class="sf-input" placeholder="الاسم">
                <input type="text" class="sf-input" placeholder="الهاتف أو البريد">
                <textarea class="sf-input" rows="3" placeholder="الرسالة"></textarea>
            </div>
            <button type="button" class="sf-btn sf-btn-primary mt-2" disabled>أرسل الاستفسار</button>
            <p class="sf-hint">وينقص: الاسم · الهاتف أو البريد · الرسالة. ولا يُطلب هنا رقم طلب ولا بيان طفل: الاستفسار ليس تقديمًا — وخلطهما يجعل الاستفسار بوابة تسجيل مُقنَّعة.</p>
            <p class="sf-hint">[ الاستفسار بحد أدنى من بيانات التواصل تُنشأ منه فرصة للمؤسسة، والمصدر «ملف المؤسسة» ]</p>
        </div>

        {{-- جولة افتراضية --}}
        <div class="sf-card p-4 mt-3 max-w-lg">
            <b class="sf-card-title">قاعدة الجولة الافتراضية</b>
            <p class="text-sm text-muted mt-1 leading-relaxed">الجولة الافتراضية أصل مخصّص لها وحالته «منشور». والفيديو التعريفي أو أي أصل «مسودة» لا يُعد جولة افتراضية — وفي الوسائط «فيديو تعريفي» حالته مسودة، فليس جولة ولو نُشر.</p>
            <a href="{{ route('schools.engine') }}" class="sf-btn sf-btn-secondary sf-btn-sm mt-2">انطلق في محرّك الزرّ (التقديم افتراضًا)</a>
        </div>
    </section>

    {{-- =====================  التقييمات (M06 S09)  ===================== --}}
    <section id="reviews" class="pt-8">
        <div class="flex items-baseline justify-between gap-2 flex-wrap">
            <h2 class="text-xl font-bold">مراجعات أولياء الأمور</h2>
            <x-schools::rating :scope="'نطاقها المؤسسة لا الفرع'" />
        </div>
        <p class="sf-hint mt-0.5">ثلاث معروضة من 38 · اسمُ صاحب المراجعة تحدده سياسة المنصة. والمراجعات تصل من أولياء الأمور عبر المنصة ولا تُنشأ من لوحة المؤسسة، ولا تملك المؤسسة تغيير تقييم أو حذف مراجعة من طرف واحد خارج سياسة الإشراف.</p>
        <div class="flex flex-col gap-3 mt-3 max-w-2xl">
            @foreach (config('sfpublic.reviews') as $rev)
                <article class="sf-card p-4">
                    <div class="sf-badge badge-gray">{{ $rev['branch'] }}</div>
                    <p class="text-sm mt-2">{{ $rev['text'] }}</p>
                    @if ($rev['reply'])
                        <div class="mt-3 p-3 rounded-xl bg-[#FAF8F4] border border-line text-sm">
                            <b class="text-xs">رد المؤسسة</b>
                            <p class="mt-1 leading-relaxed">{{ $rev['reply'] }}</p>
                        </div>
                    @endif
                    <div class="sf-hint mt-2">{{ $rev['date'] }} · {{ $rev['branch'] }} · [ ] اسم صاحب المراجعة تحدده سياسة المنصة</div>
                </article>
            @endforeach
        </div>
        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm mt-3">أبلغ عن معلومة غير دقيقة — يفتح قناة منشورة، ولا يُعرض «تم الإرسال» بلا إرسال ناجح</button>
    </section>

    {{-- =====================  الموقع والوصول (M06 S03)  ===================== --}}
    <section class="pt-8">
        <h2 class="text-xl font-bold">الموقع والوصول</h2>
        <p class="sf-hint mt-0.5">الفروع — M06 S03</p>
        <div class="grid gap-3 md:grid-cols-2 mt-1">
            <div class="sf-card overflow-hidden">
                <div class="schools-neutral schools-media-tile h-44 border-0 rounded-none relative">
                    <div class="absolute inset-0 opacity-50" style="background-image:
                      linear-gradient(0deg, transparent 24%, #E5E0D5 25%, #E5E0D5 26%, transparent 27%, transparent 50%, #E5E0D5 51%, #E5E0D5 52%, transparent 53%),
                      linear-gradient(90deg, transparent 24%, #E5E0D5 25%, #E5E0D5 26%, transparent 27%);" aria-hidden="true"></div>
                    <span class="absolute top-2 start-2 sf-badge badge-gray" dir="ltr">30.0626 , 31.3219</span>
                    <span class="absolute bottom-2 start-2 text-xs text-muted">موقع فرع مدينة نصر على الخريطة — مركز المنطقة، تقريبي — ولا عنوان مبنى منشور، فلا يُرسَم دبّوس دقيق</span>
                </div>
            </div>
            <div class="sf-card p-4 text-sm flex flex-col gap-2">
                <div class="flex items-start justify-between gap-2"><b>فرع مدينة نصر</b><span class="sf-badge badge-primary">M06 S03</span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">العنوان</span><span>{{ config('sfpublic.branches.nasr.location') }}</span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">مكتب القبول</span><span>{{ config('sfpublic.branches')[config('sfpublic.branch_default')]['reception'] }}</span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">مدخل الزيارة</span><span><span class="schools-blank">غير منشور</span></span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">مناطق المواصلات</span><span><span class="schools-blank">غير منشورة</span></span></div>
                <p class="sf-hint">والخدمة «متاحة حسب الخط»، فلا تُرسَم تغطية تقديرية.</p>
            </div>
        </div>
    </section>

    {{-- =====================  التواصل (M06 S02 · M06 S03)  ===================== --}}
    <section id="contact" class="pt-8">
        <h2 class="text-xl font-bold">التواصل</h2>
        <p class="sf-hint mt-0.5">من البيانات الأساسية M06 S02 · وصفحة الفرع M06 S03</p>
        <div class="grid gap-3 md:grid-cols-2 mt-3 items-start">
            <div class="sf-card p-4 text-sm flex flex-col gap-2">
                <div class="flex items-start justify-between gap-2 flex-wrap"><b>فرع مدينة نصر</b><span class="sf-badge badge-primary">M06 S03</span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">الهاتف</span><span class="bidi-ltr" dir="ltr">{{ config('sfpublic.branches.nasr.phone') }}</span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">مواعيد الاستقبال</span><span>{{ config('sfpublic.branches')[config('sfpublic.branch_default')]['reception'] }}</span></div>
                <p class="sf-hint">عنوان الفرع وخريطته في قسم «زيارة المدرسة» أعلاه، فلا يتكرر هنا.</p>
            </div>
            <div class="sf-card p-4 text-sm flex flex-col gap-2">
                <div class="flex items-start justify-between gap-2 flex-wrap"><b>المؤسسة</b><span class="sf-badge badge-primary">M06 S02</span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">هاتف التواصل العام</span><span class="schools-blank">[ ] لم تُنشر</span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">البريد الإلكتروني العام</span><span class="schools-blank">[ ] لم تُنشر</span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">الموقع الإلكتروني</span><span class="schools-blank">[ ] اختياري</span></div>
                <div class="flex items-start justify-between gap-2"><span class="text-muted">الروابط الاجتماعية</span><span class="schools-blank">[ ] اختياري</span></div>
                <p class="sf-hint">هذه حقول معلنة في البيانات الأساسية ولم تُملأ بعد، فتظهر بعلامتها ولا يُختلق لها رقم ولا بريد.</p>
            </div>
        </div>
    </section>

    {{-- =====================  الأسئلة الشائعة  ===================== --}}
    <section id="faq" class="pt-8">
        <h2 class="text-xl font-bold">الأسئلة الشائعة</h2>
        <p class="sf-hint mt-0.5">أسئلة يجيب عنها المنشور وحده — ولا إجابة مُختلَقة لسؤال لا بيان له.</p>
        <div class="flex flex-col gap-2 mt-3 max-w-3xl">
            @foreach ([
                ['هل التقييم من المنصة؟', 'لا — التقييم من مراجعات أولياء الأمور عبر المنصة (M06 S09)، نطاقه المؤسسة لا الفرع، وليس حكمًا من المنصّة ولا من جهة اعتماد.'],
                ['هل «التقديم مفتوح» يعني وجود مقعد مضمون؟', 'لا — التقدّم ليس قبولًا، وإرسال الطلب ليس ضمانًا للمقعد. حالة التوفّر حقل منشور لم تُنشر قيمته، فشارتها تُخفى ولا تُشتق من رقم المقاعد.'],
                ['هل تُستنتج معلومات غير منشورة من الصفحة؟', 'لا — ما يُعرض هنا إنما من الحقول المنشورة في اللوحة، والمفقود يُعلن كحالة «غير منشور»، ولا يخترع للملف رقم أو حالة أو صورة. الربط مع الموديولات المالكة (M05 · M06 · M03 · M11 S04) هو الخطوة التالية للتنفيذ.'],
                ['هل تُعرض صور أو جولة غير منشورة؟', 'لا — ثلاث صور منشورة من الوسائط (M06 S07)، والمسودات لا تظهر في الملف العام، والبديل محايد لا يوحي بأنه صورة حقيقية.'],
            ] as $faq)
                <details class="sf-card p-4">
                    <summary class="cursor-pointer font-medium text-sm">{{ $faq[0] }}</summary>
                    <p class="text-sm text-muted mt-2 leading-relaxed">{{ $faq[1] }}</p>
                </details>
            @endforeach
        </div>
    </section>

    {{-- =====================  الثقة ومصدر المعلومة  ===================== --}}
    <section class="pt-8">
        <h2 class="text-xl font-bold">الثقة ومصدر المعلومة</h2>
        <p class="sf-hint mt-0.5">أربعة أشياء لا تُخلَط:</p>
        <div class="grid gap-3 sm:grid-cols-2 mt-1">
            @foreach ([
                ['ملف تديره المدرسة', 'لم يتسلّمه بعد — وحين يتسلّمه يعني أنها تحدّثه، لا أن تعليمها جيّد.'],
                ['معلومة تحقّقت منها المنصّة', 'لا تحقّقت — ولو وُجِد لقيل ما الذي تحقّقت منه بالضبط وتاريخُه.'],
                ['ترخيص أو اعتماد أو عضوية', 'ترخيص من وزارة التربية والتعليم · بلا دليل مرفوع فلا شارة «سارٍ». ولا تُحوِّل عضوية إلى اعتماد.'],
                ['مراجعة ولي أمر', 'رأي شخصي بنطاق المؤسسة. وليست حكمًا من المنصّة ولا من جهة اعتماد.'],
            ] as $trust)
                <div class="sf-card p-4 text-sm">
                    <b class="block">{{ $trust[0] }}</b>
                    <p class="text-muted text-xs mt-1.5 leading-relaxed">{{ $trust[1] }}</p>
                </div>
            @endforeach
        </div>
        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm mt-4">أبلغ عن معلومة غير دقيقة</button>
    </section>

    <div class="schools-divider mt-8 flex items-center gap-2 text-xs text-muted">
        <span>School Finder — صفحة المؤسسة · الإصدار 7 · منشور 12 سبتمبر 2026 · وتُحدَّث قيمتها لحظة العرض من موديولاتها.</span>
    </div>
</div>
@endsection
