@extends('public.layout')
@section('title', 'School Finder — اعرف قبل أن تقرّر')
@section('demo_note', 'بيئة نموذج. مؤسسة نموذجية وُضعت لهذا النموذج — لا توجد مدرسة بهذا الاسم، فلا تُنسَب الأرقام إلى مدرسة قائمة. وكل قيمة هنا تحمل نطاقها ومصدرها وحالة نشرها وتاريخها.')

@section('content')
{{-- §1.4: ممنوع بانر إعلاني فوق الهيرو أو فوق وحدة البحث — أعلى الصفحة للبحث لا للإعلان --}}
<section class="bg-surface border-b border-line">
    <div class="max-w-6xl mx-auto px-4 py-10">
        <div class="max-w-3xl">
            <h1 class="text-3xl md:text-4xl font-bold leading-snug">اعرف قبل أن تقرّر</h1>
            <p class="mt-3 text-muted leading-relaxed">
                ابحث في المؤسسات التعليمية — مدارس وحضانات وأكاديميات — بالرسوم والبرامج والأماكن المنشورة، لا بالوعود.
            </p>
        </div>

        {{-- وحدة البحث — المبدّل الصغير أعلى الوحدة، لا حقل رابع، والافتراضي «مدارس» --}}
        <div class="sf-card p-4 mt-7" x-data="{ type: 'schools' }">
            <div class="flex flex-wrap items-center gap-2 mb-1">
                <button type="button" class="schools-grade-chip is-on" :class="type === 'schools' && 'is-on'" @click="type = 'schools'">مدارس</button>
                <button type="button" class="schools-grade-chip" :class="type === 'nurseries' && 'is-on'" @click="type = 'nurseries'">حضانة</button>
                <button type="button" class="schools-grade-chip" :class="type === 'academies' && 'is-on'" @click="type = 'academies'">أكاديمية</button>
            </div>
            <p class="sf-hint">مبدّل صغير أعلى وحدة البحث، لا حقل رابع — و«المؤسسات التعليمية» مظلّة جامعة في العناوين والتقارير لا خيار للمستخدم</p>
            <form action="{{ route('schools.search') }}" method="get" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4 mt-3">
                <div>
                    <label class="sf-label" for="home-region">المنطقة</label>
                    <select id="home-region" class="sf-input"><option>اختر</option><option>القاهرة — مدينة نصر</option><option>القاهرة — التجمع الخامس</option></select>
                </div>
                <div>
                    <label class="sf-label" for="home-stage">المرحلة أو الصف</label>
                    <select id="home-stage" class="sf-input">
                        <option>اختر</option>
                        @foreach (config('sfpublic.grades') as $g)
                            <option>{{ $g }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="sf-label" for="home-board">البورد أو المنهج</label>
                    <select id="home-board" class="sf-input"><option>اختر</option><option>وطني لغات</option></select>
                </div>
                <div class="flex items-end">
                    <a href="{{ route('schools.search') }}" class="sf-btn sf-btn-primary sf-btn-lg w-full">ابحث</a>
                </div>
                <p class="sm:col-span-2 lg:col-span-4 sf-hint">
                    وداخل الفلاتر المتقدّمة: العام الدراسي. ووحدة التسعير لهذا النوع «سنوي»، ووحدة التوفّر «الصف» —
                    <a class="text-ink underline" href="{{ route('schools.search') }}">الفلاتر المتقدّمة</a>.
                </p>
            </form>
        </div>
    </div>
</section>

<div class="max-w-6xl mx-auto px-4 py-8 flex flex-col gap-10">

    {{-- اكتشف المؤسسات المناسبة — قائمة «اكتشف» كما تفرضها Taxonomy: ستة مداخل --}}
    <section aria-labelledby="discover">
        <h2 id="discover" class="text-xl font-bold mb-4">اكتشف المؤسسات المناسبة</h2>
        <p class="sf-hint mb-4">قائمة «اكتشف» كما تفرضها Taxonomy — ستة مداخل. الثلاثة الأولى أفعال فعلية، والباقية مداخل تصفّح تحتاج ما لا يملكه النموذج فتظهر بحالة صفرية معلنة لا بمؤسسات مختلقة.</p>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <a href="{{ route('schools.school') }}" class="sf-card p-5 hover:border-primary-300 transition-colors">
                <div class="text-lg font-display font-semibold">المدارس</div>
                <div class="text-xs text-muted mt-1.5">مدخل فعلي — النموذج يحمل مؤسسة واحدة بهذا النوع: بفرعين</div>
                <div class="mt-3 sf-badge badge-primary">1 مؤسسة · فرعان</div>
            </a>
            <div class="sf-card p-5 opacity-60" title="مدخل تصفّح — يُملأ حين تتوفر حضانات في النموذج">
                <div class="text-lg font-display font-semibold">الحضانات</div>
                <div class="text-xs text-muted mt-1.5">لا مؤسسات للنوع في النموذج — حالته الصفرية المعلنة</div>
                <div class="mt-3 sf-badge badge-gray">0 مؤسسة</div>
            </div>
            <div class="sf-card p-5 opacity-60" title="مدخل تصفّح — يُملأ حين تتوفر أكاديميات في النموذج">
                <div class="text-lg font-display font-semibold">الأكاديميات</div>
                <div class="text-xs text-muted mt-1.5">لا مؤسسات للنوع في النموذج — حالته الصفرية المعلنة</div>
                <div class="mt-3 sf-badge badge-gray">0 مؤسسة</div>
            </div>
            <div class="sf-card p-5 opacity-60">
                <div class="text-lg font-display font-semibold">حسب المنطقة</div>
                <div class="text-xs text-muted mt-1.5">يحتاج مؤسساتٍ في مناطق متعدّدة — ووحدة النموذج بفرعين في مدينتين</div>
                <div class="mt-3 sf-badge badge-gray">مدخل تصفّح</div>
            </div>
            <div class="sf-card p-5 opacity-60">
                <div class="text-lg font-display font-semibold">حسب المنهج / البرنامج</div>
                <div class="text-xs text-muted mt-1.5">يحتاج أكثر من منهج — والنموذج منهج واحد «وطني لغات»</div>
                <div class="mt-3 sf-badge badge-gray">مدخل تصفّح</div>
            </div>
            <div class="sf-card p-5 opacity-60">
                <div class="text-lg font-display font-semibold">التقديم / التسجيل مفتوح الآن</div>
                <div class="text-xs text-muted mt-1.5">يحتاج فهرسًا عبر المؤسسات — لا مؤسسة واحدة</div>
                <div class="mt-3 sf-badge badge-gray">مدخل تصفّح</div>
            </div>
        </div>
    </section>

    {{-- Native Ad 01 — بعد قسم «اكتشف» (الحد: وحدتان كبيرتان في الرئيسية) --}}
    <x-schools::ad-slot slotName="Native Ad 01" position="بعد قسم «اكتشف» — ممنوع فوق الهيرو أو وحدة البحث (§2.2)" :ad="config('sfpublic.ads.home.01')" />

    {{-- كيف تعمل — رحلة ولي الأمر المعتمدة --}}
    <section aria-labelledby="how">
        <h2 id="how" class="text-xl font-bold mb-1.5">كيف تعمل</h2>
        <p class="sf-hint mb-4">رحلة ولي الأمر المعتمدة: اكتشاف ← فهم ← إجراء ← تسجيل ← متابعة.</p>
        <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 list-none p-0 m-0">
            @foreach ([
                ['n' => 1, 't' => 'ابحث', 'd' => 'اختر النوع ثم المنطقة والسياق — والحقول تتبدّل بالنوع'],
                ['n' => 2, 't' => 'افتح الملف', 'd' => 'الرسوم والبرامج والمرافق والمواعيد — ولا رقم غير منشور'],
                ['n' => 3, 't' => 'قارن أو احجز', 'd' => 'المقارنة اللحظية وزيارة تُحجَز بلا حساب — والتأكيد بحساب'],
                ['n' => 4, 't' => 'قدّم وتابع', 'd' => 'التقديم أو التسجيل بحساب، والمتابعة على ثلاثة محاور منفصلة'],
            ] as $step)
                <li class="sf-card p-5">
                    <span class="schools-step-num w-8 h-8 rounded-full bg-ink text-white font-display font-bold">{{ $step['n'] }}</span>
                    <div class="mt-3 font-display font-semibold">{{ $step['t'] }}</div>
                    <p class="text-xs text-muted mt-1.5 leading-relaxed">{{ $step['d'] }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Native Ad 02 — بعد «كيف تعمل» أو قبل «التقديم مفتوح الآن» --}}
    <x-schools::ad-slot slotName="Native Ad 02" position="بعد «كيف تعمل» — الحد: وحدتان كبيرتان لا أكثر" :ad="config('sfpublic.ads.home.02')" />

    {{-- التقديم / التسجيل مفتوح الآن — واحدة واحدة فقط في النموذج بفرعيها (قائمة فعلية لا ممتلئة بالمخترع) --}}
    <section aria-labelledby="open-admissions">
        <div class="flex items-baseline justify-between gap-3 flex-wrap mb-3">
            <h2 id="open-admissions" class="text-xl font-bold">التقديم / التسجيل مفتوح الآن</h2>
            <p class="sf-hint">بتاريخ النموذج 19 سبتمبر 2026 — واحدة واحدة فقط في النموذج، بفرعيها، ولا تُملأ القائمة بمؤسسات لتبدو ممتلئة</p>
        </div>
        <div class="grid gap-3 md:grid-cols-2">
            @foreach (config('sfpublic.results') as $r)
                @php($b = config('sfpublic.branches.' . $r['branch']))
                <article class="sf-card p-5 flex flex-col gap-2">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="sf-badge badge-green"><span class="sf-dot"></span> التقديم مفتوح</span>
                        <span class="text-xs text-muted">العام 2026–2027</span>
                    </div>
                    <a href="{{ route('schools.school') }}" class="font-display font-semibold text-ink hover:underline">{{ $r['carrier'] }}</a>
                    <p class="text-xs text-muted leading-relaxed">
                        {{ $b['class_capacity'] }} معروضًا · فترة الفرع: {{ $b['admission_period'] }}
                    </p>
                    <p class="sf-hint">[ حالة التوفّر غير منشورة — فلا شارة أماكن، تُخفى لا تُخمَّن (§4) ]</p>
                    <div class="mt-1">
                        <a href="{{ route('schools.school') }}" class="sf-btn sf-btn-secondary sf-btn-sm">افتح الملف</a>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

{{-- §1.4: قواعد المواضع الأصيلة — §2.2 و§2.3 --}}
<section class="flex flex-col gap-4">
    <section aria-labelledby="ad-rules" class="sf-card overflow-hidden">
        <div class="p-4 pb-2">
            <h2 id="ad-rules" class="sf-card-title">قواعد المواضع الأصيلة في الرئيسية — §2.2 و§2.3: مواضع إعلانات الرئيسية</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="sf-table min-w-[40rem]">
                <thead><tr><th>الموضع</th><th>الاستخدام</th><th>ممنوع</th><th>في هذه الصفحة</th></tr></thead>
                <tbody>
                    <tr>
                        <td class="font-medium">Native Ad 01</td>
                        <td>بعد قسم «اكتشف المؤسسات المناسبة»</td>
                        <td class="text-muted">بانر فوق الهيرو أو البحث</td>
                        <td>{{ config('sfpublic.ads.home.01') ? 'مُملأ بحملة «' . config('sfpublic.ads.home.01.name') . '» المنشورة (M07) — داخل فترة طيرانها وبنوعٍ مُسنَد' : '[ لا حملة معروضة: لا حِملة نشطة منشورة بنوعٍ مُسنَد ]' }}</td>
                    </tr>
                    <tr>
                        <td class="font-medium">Native Ad 02</td>
                        <td>بعد «كيف تعمل» أو قبل «التقديم مفتوح الآن»</td>
                        <td class="text-muted">Popup / Interstitial</td>
                        <td>{{ config('sfpublic.ads.home.02') ? 'مُملأ بحملة «' . config('sfpublic.ads.home.02.name') . '» المنشورة (M07) — والشروط نفسها' : '[ لا حملة معروضة ]' }}</td>
                    </tr>
                    <tr>
                        <td class="font-medium">الحد</td>
                        <td>وحدتان كبيرتان في الرئيسية</td>
                        <td class="text-muted">أكثر من وحدتين</td>
                        <td>الحملات المعتبرة المعرَضة في هذين الموضعين لا أكثر — والحدُّ لا يُتجاوَز</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="sf-hint">أنواع حملات الرئيسية (§2.2) من مجالٍ مقفول حقل <b class="bidi-ltr" dir="ltr">campaign_type</b> في سجّل M07 — والموضع لا يظهر بحملة مجهولة النوع؛ لذا كل حملة لم يُسند لها نوع تبقى خارج العرض وسمًا لا بعرضه.</p>
    </section>
    <section class="sf-card p-4 text-[0.75rem] text-muted leading-relaxed">
        <b class="text-ink">وممنوعات §2.3: سارية هنا</b>
        <p class="mt-1">لا إعلان لمنافس داخل ملف مؤسسةٍ مفتوح · لا إعلان داخل جدول المقارنة · لا نافذة إعلانية عند البحث أو التقديم · وشارة «إعلان مميز» دائمةٌ ولا تختلط بشارة التوثيق — والتوثيق بيد المنصّة.</p>
    </section>
</section>
@endsection
