@extends('public.layout')
@section('title', 'ابحث عن مؤسسة تعليمية')
@section('demo_note', 'مبنية على مواصفة Rev 2 — والنموذج يحمل مؤسسة واحدة من نوع مدرسة. المبدّل والسياق والبطاقة والفرز ومواضع الإعلان ودرج المقارنة كلها منفصلة كما تفرض المواصفة. أما الحضانات والأكاديميات فلا مؤسسات لها في النموذج، فتظهر بحالتها الصفرية المعلنة لا بمؤسسات مختلقة — وهذا نفسه تنفيذ للقاعدة: «لا تُملأ صفحة بلا نتائج بإعلانات، ولا يُخمَّن ما لم يُنشر».')

@section('content')
{{-- رسالة تخطي النتائج لقارئ الشاشة --}}
<a href="#results" class="sr-only">تخطَ إلى النتائج</a>

<div class="max-w-6xl mx-auto px-4 py-6">
    {{-- وحدة البحث ثابتة أعلى الصفحة — والحقول الناقصة تُعلن لا تُخمَّن --}}
    <section class="sf-card p-4">
        <h1 class="text-xl font-bold mb-3">ابحث عن مؤسسة تعليمية</h1>
        <div class="flex flex-wrap items-center gap-2 mb-3">
            <button type="button" class="schools-grade-chip is-on">الكل</button>
            <a href="{{ route('schools.search') }}" class="schools-grade-chip">مدارس</a>
            <button type="button" class="schools-grade-chip opacity-60" title="لا مؤسسات حضانة في النموذج">حضانات</button>
            <button type="button" class="schools-grade-chip opacity-60" title="لا مؤسسات أكاديمية في النموذج">أكاديميات</button>
        </div>
        <p class="sf-hint -mt-2 mb-3">«المؤسسات التعليمية» مظلّة جامعة في العناوين والتقارير، وليست خيارًا رابعًا للمستخدم.</p>
        <div class="grid gap-2 sm:grid-cols-3">
            <div>
                <label class="sf-label" for="s-region">المنطقة</label>
                <select id="s-region" class="sf-input">
                    <option>اختر</option>
                    <option>القاهرة — مدينة نصر</option>
                    <option>القاهرة — التجمع الخامس</option>
                </select>
            </div>
            <div>
                <label class="sf-label" for="s-type">نوع المؤسسة</label>
                <select id="s-type" class="sf-input"><option>اختر</option><option>مدارس</option></select>
            </div>
            <div class="flex items-end gap-2">
                <a href="{{ route('schools.search') }}" class="sf-btn sf-btn-primary w-full">ابحث</a>
            </div>
        </div>
        <p class="sf-hint">عند اختيار نوع محدد تتغير بقية الحقول تلقائيًا. [ البحث النصّي يحتاج فهرسًا لأكثر من مؤسسة، والمرشّحات تحته تعمل فعلًا. ]</p>
    </section>

    <div class="flex items-baseline justify-between gap-3 flex-wrap mt-6">
        <h1 class="text-2xl font-bold">2 نتائج · <button type="button" class="text-sm font-medium underline underline-offset-4">فلاتر متقدمة</button></h1>
        <div class="flex items-center gap-1.5">
            <button type="button" class="sf-chip is-active">قائمة</button>
            <button type="button" class="sf-chip" title="لا إحداثيات منشورة للمؤسسات في النموذج، و«البحث في هذه المنطقة» يحتاجها">خريطة <span class="sf-pill">معطّل</span></button>
        </div>
    </div>

    <div class="grid lg:grid-cols-[17rem_minmax(0,1fr)] gap-5 mt-4 items-start">
        {{-- الفلاتر — تتبدَّل بنوع المؤسسة. وتحت كل حقلٍ الشاشة التي تملك الحقل --}}
        <aside class="sf-card p-4 flex flex-col gap-4 order-2 lg:order-1" aria-label="الفلاتر">
            <div class="flex items-center justify-between">
                <h2 class="sf-card-title">الفلاتر</h2>
                <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm">مسح</button>
            </div>

            <div>
                <span class="sf-label">المنطقة</span>
                <div class="flex flex-col gap-1.5 text-sm">
                    @foreach (config('sfpublic.branch_names') as $branchName)
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded"> <span>{{ $branchName }}</span> <span class="schools-src ms-auto">ملف المؤسسة · الفروع — M06 S03</span></label>
                    @endforeach
                </div>
            </div>

            <div>
                <span class="sf-label">المرحلة</span>
                <div class="flex flex-col gap-1.5 text-sm">
                    @foreach (['رياض الأطفال', 'الابتدائي', 'الإعدادي'] as $s)
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded"> {{ $s }}</label>
                    @endforeach
                    <p class="schools-src">ملف المؤسسة · التعليم والبرامج — M06 S04</p>
                </div>
            </div>

            <div>
                <span class="sf-label">أقصى مصروفات سنوية</span>
                <div class="flex flex-col gap-1.5 text-sm">
                    @foreach (['حتى 40٬000 ر.س', 'حتى 50٬000 ر.س', 'حتى 60٬000 ر.س', 'حتى 70٬000 ر.س'] as $f)
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded"> {{ $f }}</label>
                    @endforeach
                    <p class="schools-src">دليل الرسوم · الإصدار المعتمد — M05 S03</p>
                </div>
            </div>

            <div>
                <span class="sf-label">مرافق وخدمات</span>
                <div class="flex flex-col gap-1.5 text-sm">
                    @foreach (config('sfpublic.facilities') as $f)
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded"> {{ $f['name'] }}</label>
                    @endforeach
                    <p class="schools-src">ملف المؤسسة · المرافق والخدمات — M06 S05</p>
                </div>
            </div>

            <div>
                <span class="sf-label">نوع المدرسة</span>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" class="sf-chip" title="حقل جديد — لا قيمة منشورة">حكومية</button>
                    <button type="button" class="sf-chip" title="حقل جديد — لا قيمة منشورة">خاصة عربي</button>
                    <button type="button" class="sf-chip" title="حقل جديد — لا قيمة منشورة">خاصة لغات</button>
                    <button type="button" class="sf-chip" title="حقل جديد — لا قيمة منشورة">دولية</button>
                </div>
                <p class="sf-hint">حقل جديد — لا قيمة منشورة حتى تُنشر قيمها</p>
            </div>

            <div>
                <span class="sf-label">تكوين الطلاب</span>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" class="sf-chip">بنين</button>
                    <button type="button" class="sf-chip">بنات</button>
                    <button type="button" class="sf-chip">بنين وبنات غير مختلطة</button>
                    <button type="button" class="sf-chip">مختلط</button>
                </div>
                <p class="sf-hint">حقل جديد — لا قيمة منشورة</p>
            </div>

            <div>
                <span class="sf-label">الاعتمادات</span>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" class="sf-chip">وزارة التربية والتعليم</button>
                    <button type="button" class="sf-chip">Cambridge International</button>
                    <button type="button" class="sf-chip">Pearson Edexcel</button>
                    <button type="button" class="sf-chip">IB</button>
                    <button type="button" class="sf-chip">Cognia</button>
                    <button type="button" class="sf-chip">AdvancED</button>
                </div>
                <p class="sf-hint">حقل جديد — تمنحه جهة الاعتماد، فلا قيمة قبل أن تُملأ من اللوحة</p>
            </div>

            <div class="schools-divider pt-3 flex flex-col gap-1.5">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="rounded"> التقديم مفتوح الآن</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="rounded"> أماكن متاحة</label>
            </div>
        </aside>

        {{-- النتائج --}}
        <div class="order-1 lg:order-2 flex flex-col gap-4" id="results">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <div class="flex items-center gap-2 text-sm">
                    <span class="text-muted">الترتيب:</span>
                    <button type="button" class="sf-chip is-active">الأكثر صلة</button>
                    <button type="button" class="sf-chip">الأقرب</button>
                    <button type="button" class="sf-chip">الأعلى تقييمًا</button>
                    <button type="button" class="sf-chip">الرسوم: الأقل</button>
                    <button type="button" class="sf-chip">الرسوم: الأعلى</button>
                </div>
            </div>

            {{-- موضع الإعلان الأول — قبل أول نتيجة عضوية (M07) — الحملة الحيّة أو وسمها --}}
            @if (config('sfpublic.ads.search'))
                <div class="flex items-center gap-2 text-[0.688rem] text-muted">
                    <span class="sf-badge badge-purple">إعلان مميز · Sponsored</span>
                    <span class="sf-pill">{{ config('sfpublic.ads.search.window') }}</span>
                    <span>الموضع الأول — قبل أول نتيجة عضوية · من حملة «{{ config('sfpublic.ads.search.name') }}» المنشورة (M07). الإعلان لا يغيّر الترتيب العضوي ولا درجة المطابقة، والحد الأقصى في الصفحة الأولى اثنان.</span>
                </div>
                <div class="sf-card p-4 overflow-hidden flex flex-col gap-2" style="border-style: dashed;">
                    <b class="text-ink text-base">{{ config('sfpublic.ads.search.headline') }}</b>
                    <p class="text-sm leading-relaxed">{{ config('sfpublic.ads.search.body') }}</p>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="sf-btn sf-btn-primary sf-btn-sm opacity-60 cursor-not-allowed">{{ config('sfpublic.ads.search.cta') }}</span>
                        <span class="text-[0.688rem] text-muted">{{ config('sfpublic.ads.search.landing') }}</span>
                    </div>
                    <p class="sf-hint">{{ config('sfpublic.ads.owner') }}</p>
                </div>
            @else
                <div class="text-[0.688rem] text-muted leading-relaxed sf-card p-4" style="border-style: dashed;">
                    <b>لا حملة ممولة ظاهرة الآن</b> — الموضع الأول يُملأ من حملات المؤسسة المنشورة داخل فترة طيرانها (M07). الإعلان لا يغيّر الترتيب العضوي ولا درجة المطابقة، والحد الأقصى في الصفحة الأولى اثنان.
                </div>
            @endif

            {{-- الموضع الثاني لم يُستحق: يأتي بعد 4–6 نتائج عضوية، والنتائج هنا 2 — فلا يُقحم إعلان بين نتيجتين --}}
            <div class="text-[0.688rem] text-muted leading-relaxed">
                <b>الموضع الثاني لم يُستحق</b> — الموضع الثاني يأتي بعد 4–6 نتائج عضوية، والنتائج هنا 2. والحدُّ الأقصى للإعلانات في الصفحة الأولى اثنان، فلا يُقحم إعلانٌ بين نتيجتين.
            </div>
            <x-schools::school-card :r="config('sfpublic.results.0')" />
            <x-schools::school-card :r="config('sfpublic.results.1')" />

            <!-- مصفوفة الضيف التعبيرية -->
            <section class="sf-card overflow-hidden mt-2" aria-labelledby="guest-matrix">
                <div class="bg-[#FAF8F4] border-b border-line px-4 py-2.5">
                    <h2 id="guest-matrix" class="sf-card-title">ما يحتاج حسابًا وما لا يحتاج</h2>
                    <p class="text-[0.688rem] text-muted mt-0.5">المقارنة اللحظية ومواعيد الزيارة مفتوحتان؛ الحفظ والتأكيد والتقديم تحتاج حسابًا</p>
                </div>
                <div class="p-4">
                    <table class="sf-table max-w-2xl">
                        <thead>
                            <tr><th>الإجراء</th><th>ضيف</th><th>يحتاج حسابًا</th></tr>
                        </thead>
                        <tbody>
                            @foreach ([
                                ['البحث والفلترة', '✓', ''],
                                ['فتح الملف العام', '✓', ''],
                                ['الرسوم والبرامج والمرافق', '✓', ''],
                                ['التقييمات', '✓', ''],
                                ['المقارنة اللحظية', '✓', ''],
                                ['رؤية مواعيد الزيارة', '✓', ''],
                                ['إرسال استفسار', '✓', ''],
                                ['حفظ مؤسسة', '', '✓'],
                                ['تأكيد حجز زيارة', '', '✓'],
                                ['بدء التقديم أو التسجيل', '', '✓'],
                                ['متابعة الطلب', '', '✓'],
                                ['حفظ المقارنة', '', '✓'],
                            ] as $g)
                                <tr>
                                    <td class="font-medium">{{ $g[0] }}</td>
                                    <td class="w-16">{!! $g[1] ? '<b>✓</b>' : '' !!}</td>
                                    <td class="w-28">{{ $g[2] ? '✓' : '' }}</td>
                                </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <p class="sf-hint">الاستفسار يُرسَل بحدٍّ أدنى من بيانات التواصل وتُنشأ منه فرصة للمؤسسة، ويُعرض إنشاء الحساب بعد الإرسال خيارًا — لا جدارًا قبله.</p>
                </div>
            </section>
        </div>
    </div>
</div>

{{-- درج المقارنة الحظر — من المفضلة النتيجتين، ولا يمتدد أنواعًا أخرى --}}
<x-schools::compare-tray />
@endsection
