@extends('public.layout')
@section('title', 'تقديم إلى '.config('sfpublic.org.name_ar'))
@section('demo_note', 'واجهة ولي الأمر — خارج نطاق لوحة المؤسسة. الحقول واحدة، وعرضها يتبع من يملأ: تعبئة الموظف صفحة واحدة طويلة (M04 S02)، وهذه خمس خطوات لمن يرى النموذج أول مرة.')

@section('content')
<div class="max-w-5xl mx-auto px-4 py-6 flex flex-col gap-5">

    {{-- ترويسة السياق: الفرع والمرحلة والعام حملها زر التقديم — لا تعديل داخل النموذج --}}
    <header class="sf-card p-5">
        <div class="flex items-baseline justify-between gap-3 flex-wrap">
تقديم إلى <span>{{ config('sfpublic.org.name_ar') }}</span>
@if (config('sfpublic.default_branch.admission_open'))<span class="sf-badge badge-green"><span class="sf-dot"></span> التقديم مفتوح</span>@else<span class="sf-badge badge-amber">التقديم مغلق</span>@endif
        </div>
الفرع: <b>{{ config('sfpublic.default_branch.name') }}</b> · رياض — <b>{{ collect(config('sfpublic.grades'))->first() }}</b> · العام <b>{{ config('sfpublic.academic_year_label') }}</b>
@if (str_starts_with(config('sfpublic.default_branch.admission_period'), '['))
    [ لم تُنشر فترة التقديم من M11 S04 ] · [ لا يُحسب المتبقّي من الأيام — التاريخ المرجعي لا يحمله موديل منشور ]
@else
    فترة التقديم {{ config('sfpublic.default_branch.admission_period') }} · [ تاريخ إغلاق الفترة لا يحمله موديل منشور — لا يُحسب المتبقّي من الأيام ]
@endif
        <div class="schools-divider mt-3 text-[0.688rem] text-muted leading-relaxed">
            هذه الثلاثة لا يختارها ولي الأمر هنا: حملها زر التقديم الذي ضُغط على ملف المؤسسة، وهو زرّ لكل (برنامج × فرع × عام). تغييرها رجوع إلى الملف واختيار صفٍّ آخر — فالصف الذي لا يفتح تقديمًا لا يصل إلى هذه الشاشة أصلًا.
        </div>
    </header>

    {{-- شريط الخطوات الخمس — الخطوات مفتوحة كلها: الانتقال بينها لا يشترط اكتمال خطوة --}}
    <nav class="sf-card p-3 flex items-center gap-3 overflow-x-auto text-xs" aria-label="خطوات الطلب">
        @foreach ([
            ['السياق — الفرع والمرحلة والعام', true],
            ['ولي الأمر — من يتابع الطلب', false],
            ['الطفل — الاسم القانوني والميلاد', false],
            ['أسئلة المؤسسة — من سياسة القبول', false],
            ['المراجعة والإقرار ثم الإرسال', false],
        ] as $i => $step)
            <div class="schools-step {{ $step[1] ? 'schools-step-active' : '' }} shrink-0">
                <span class="schools-step-num">{{ $i + 1 }}</span>
                <span class="font-medium">{{ $step[0] }}</span>
            </div>
            @if (! $loop->last)
                <span class="text-muted shrink-0">←</span>
            @endif
        @endforeach
    </nav>
    <p class="sf-hint -mt-3">الخطوات مفتوحة كلها: الانتقال بينها لا يشترط اكتمال خطوة، لأن جمع البيانات يسمح بنقص أو تعبئي. الإلزام يظهر عند الإرسال وحده، ومكانه معلن في الخطوة والمراجعة.</p>

    {{-- الخطوة 1: السياق --}}
    <section class="sf-card p-5">
        <h2 class="text-lg font-bold mb-1">السياق — الفرع والمرحلة والعام</h2>
        <p class="sf-hint mb-3">لا تُجلب قيمة أخرى إلى هذه الشاشة. ولي الأمر هنا ليس في يده ملف عميل سابق، فما لم يكتبه يبقى فارغًا ولا يُخمَّن من مثال.</p>
        <div class="grid gap-3 sm:grid-cols-3">
            <div>
                <label class="sf-label" for="app-branch">الفرع <span class="sf-pill">محدَّد من زر التقديم — إلزامي قبل الإرسال</span></label>
<option>{{ config('sfpublic.default_branch.name') }} — محدَّد من زر التقديم</option></select>
            </div>
            <div>
                <label class="sf-label" for="app-grade">الصف أو المرحلة <span class="sf-pill">محدَّد من زر التقديم — إلزامي قبل الإرسال</span></label>
<option>{{ collect(config('sfpublic.grades'))->first() }} — محدَّد من زر التقديم</option></select>
            </div>
            <div>
                <label class="sf-label" for="app-year">العام الدراسي <span class="sf-pill">محدَّد من زر التقديم — مطلوب قبل أول حفظ</span></label>
<option>{{ config('sfpublic.academic_year_label') }} — محدَّد من زر التقديم</option></select>
            </div>
        </div>
        <div class="flex items-center justify-between gap-2 mt-4">
            <button type="button" class="sf-btn sf-btn-secondary" disabled>السابق</button>
            <button type="button" class="sf-btn sf-btn-primary">التالي</button>
        </div>
        <p class="sf-hint mt-2">الخطوة 1 من 5</p>
    </section>

    {{-- الخطوة 2: ولي الأمر — يُعرَّف أولاً لأن هاتفه مفتاح الربط --}}
    <section class="sf-card p-5">
        <h2 class="text-lg font-bold mb-3">ولي الأمر — من يتابع الطلب</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="sf-label" for="guardian-name">اسم ولي الأمر <span class="sf-pill sf-pill-required">إلزامي عند الإرسال</span></label><input id="guardian-name" type="text" class="sf-input" placeholder=""></div>
            <div><label class="sf-label" for="guardian-rel">صلة القرابة <span class="sf-pill sf-pill-required">إلزامي عند الإرسال</span></label><select id="guardian-rel" class="sf-input"><option>اختر</option><option>الأب</option><option>الأم</option><option>وصيّ نظامي</option></select></div>
            <div><label class="sf-label" for="guardian-phone">الهاتف <span class="sf-pill sf-pill-required">إلزامي عند الإرسال · مفتاح الربط</span></label><input id="guardian-phone" type="tel" class="sf-input" inputmode="tel" dir="ltr" placeholder="+20 …"></div>
            <div><label class="sf-label" for="guardian-email">البريد الإلكتروني <span class="sf-pill">اختياري</span></label><input id="guardian-email" type="email" class="sf-input" dir="ltr"></div>
            <div><label class="sf-label" for="guardian-job">المهنة <span class="sf-pill">اختياري</span></label><input id="guardian-job" type="text" class="sf-input"></div>
        </div>
    </section>

    {{-- الخطوة 3: الطفل --}}
    <section class="sf-card p-5">
        <h2 class="text-lg font-bold mb-3">الطفل — الاسم القانوني والميلاد</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="sf-label" for="child-first">اسم الطفل الأول <span class="sf-pill sf-pill-required">إلزامي عند الإرسال</span></label><input id="child-first" type="text" class="sf-input"></div>
            <div><label class="sf-label" for="child-rest">باقي الاسم القانوني <span class="sf-pill sf-pill-required">إلزامي عند الإرسال</span></label><input id="child-rest" type="text" class="sf-input"></div>
            <div><label class="sf-label" for="child-dob">تاريخ الميلاد <span class="sf-pill sf-pill-required">إلزامي عند الإرسال</span></label><input id="child-dob" type="date" class="sf-input" dir="ltr"></div>
            <div><label class="sf-label" for="child-gender">الجنس <span class="sf-pill">اختياري</span></label><select id="child-gender" class="sf-input"><option>اختر</option><option>ذكر</option><option>أنثى</option></select></div>
            <div><label class="sf-label" for="child-previous-school">آخر مدرسة <span class="sf-pill">اختياري</span></label><input id="child-previous-school" type="text" class="sf-input" placeholder=""></div>
            <div><label class="sf-label" for="child-emergency">جهة اتصال للطوارئ <span class="sf-pill sf-pill-required">إلزامي عند الإرسال</span></label><input id="child-emergency" type="text" class="sf-input" placeholder="اسم + هاتف — للطوارئ فقط"></div>
        </div>
    </section>

    {{-- الخطوة 4: أسئلة المؤسسة — من سياسة القبول (M11 S04) — حقولها المرئية لولي الأمر فقط (4 من 4) --}}
    <section class="sf-card p-5">
        <h2 class="text-lg font-bold mb-1">أسئلة المؤسسة — من سياسة القبول (M11 S04)</h2>
<div class="text-sm leading-relaxed"><b>سياسة القبول المعلنة:</b> {{ config('sfpublic.admission.policy') }}</div>
<div class="grid gap-3 sm:grid-cols-2 mt-3">
    @foreach (config('sfpublic.admission.form_fields') as $f)
        <div>
            <label class="sf-label" for="q-{{ $loop->index }}">{{ $f['name'] }}
                <span class="sf-pill {{ $f['required'] ? 'sf-pill-required' : '' }}">{{ $f['required'] ? 'إلزامي عند الإرسال' : 'اختياري — معلن من المؤسسة' }}</span>
            </label>
            @if ($f['kind'] === 'نعم / لا')
                <select id="q-{{ $loop->index }}" class="sf-input"><option>اختر</option><option>نعم</option><option>لا</option></select>
            @elseif ($f['kind'] === 'نص طويل')
                <textarea id="q-{{ $loop->index }}" rows="2" class="sf-input" placeholder=""></textarea>
            @elseif ($f['kind'] === 'تاريخ')
                <input id="q-{{ $loop->index }}" type="date" class="sf-input" dir="ltr">
            @elseif ($f['kind'] === 'هاتف')
                <input id="q-{{ $loop->index }}" type="tel" class="sf-input" dir="ltr" placeholder="+966 …">
            @else
                <input id="q-{{ $loop->index }}" type="text" class="sf-input">
            @endif
            <span class="text-xs text-muted mt-0.5 block">نوع الحقل: {{ $f['kind'] }} · نطاقه: {{ $f['scope'] }}@if ($f['note']) · {{ $f['note'] }} @endif</span>
        </div>
    @endforeach
</div>
@if (count(config('sfpublic.admission.form_fields')) === 0)
    <p class="sf-hint">[ لا حقول مؤسسة مرئية لولي الأمر منشورة بعد — القسم يظهر بوسمه لا بحقول مُخترعة ]</p>
@endif
<p class="sf-hint">حقول النموذج من M11 S04 — المرئية لولي الأمر وحدها، ونعينها لا نُفترَض. {{ config('sfpublic.admission.waitlist') ? config('sfpublic.admission.waitlist') : '[ قائمة الانتظار: إعداد لم يُعتمد من سياسة القبول ]' }}@if (config('sfpublic.admission.registration_open_at')) · التسجيل يبدأ {{ config('sfpublic.admission.registration_open_at') }} @endif</p>
    </section>

    {{-- الخطوة 5: المراجعة والإقرار — الإرسال يحتاج الإلزامي والإقرار، وليس السابق للتالي --}}
    <section class="sf-card p-5">
        <h2 class="text-lg font-bold mb-3">المراجعة والإقرار ثم الإرسال</h2>
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" class="mt-1 rounded">
            <span>أقرّ بصحة البيانات كما أوردتُها، وأعلم أن التقديم ليس قبولًا وإرسال الطلب ليس ضمانًا للمقعد.
                [ نص إقرار الموافقة وإصداره، ومن يملك الإرسال نيابةً — قرار لم يُحسم في اللوحة، ويظهر بوسمه ]</span>
        </label>
        <div class="flex flex-wrap items-center gap-2 mt-4">
            <button type="button" class="sf-btn sf-btn-secondary">حفظ ومتابعة لاحقًا</button>
            <button type="button" class="sf-btn sf-btn-primary" disabled>إرسال الطلب</button>
            <span class="sf-hint">الحفظ يُنشئ رقم الطلب · الإرسال يحتاج الإلزامي والإقرار</span>
        </div>
    </section>

    {{-- حالة الطلب — لا رقم قبل أول حفظ ناجح، ولا رقم مؤقت يُربك ولي الأمر والمؤسسة --}}
    <section class="sf-card p-5 border-dashed" style="border-style: dashed;">
        <b class="sf-card-title">حالة الطلب</b>
        <div class="grid gap-2 sm:grid-cols-3 mt-2 text-sm">
            <div><span class="text-muted block text-xs">رقم الطلب — يُنشأ بعد أول حفظ ناجح</span><span class="schools-blank">لم تُنشأ بعد</span></div>
العام الدراسي</span><b>{{ config('sfpublic.academic_year_label') }}</b>
            <div><span class="text-muted block text-xs">الحالة</span><b>لم تُحفَظ بعد</b></div>
        </div>
        <div class="mt-3 p-3 rounded-xl red-tint flex flex-col gap-1" style="background-color: var(--color-red-100); color: var(--color-red-700);">
            <b class="text-sm">إرسال معطَّل: احفظ أولًا — أول حفظ ناجح هو ما يُنشئ رقم الطلب</b>
            <div class="text-xs">الإلزامي: 7 من 10 حقول إلزاميًا ناقصًا. ما ينقص:
                اسم ولي الأمر · صلة القرابة · الهاتف · الاسم الأول للطفل · باقي الاسم القانوني · تاريخ الميلاد · جهة اتصال للطوارئ</div>
        </div>
        <p class="sf-hint mt-2">ما ينقص يُعرض باسمه لا بشرطة سرية — ورقم الطلب معرّف أعمال يُنشأ بعد نجاح أول حفظ حقيقي، ولا يُظهر رقم قبل ذلك ولا رقم مؤقت.</p>
    </section>

    {{-- ما يصل إلى لوحة المؤسسة — سجلّان لا أكثر بلا تكرار --}}
    <section class="sf-card p-5">
        <b class="sf-card-title">ما يصل إلى لوحة المؤسسة — سجلّان لا أكثر، وبلا تكرار</b>
        <div class="grid gap-2 sm:grid-cols-2 mt-2 text-sm">
            <div class="p-3 rounded-xl border border-line bg-[#FAF8F4]">
                <b>فرصة</b>
                <p class="text-muted text-xs mt-1 leading-relaxed">إن لم تكن قائمة بالسياق نفسه — مصدرها «ملف المؤسسة»، ونقطة تحويلها «بدء تقديم». مرحلة CRM للفرصة تصبح «تم التحويل للتقديم» بالحدث لا بالسحب.</p>
            </div>
            <div class="p-3 rounded-xl border border-line bg-[#FAF8F4]">
                <b>طلب</b>
                <p class="text-muted text-xs mt-1 leading-relaxed">واحد بحالة «مرسَل»، ورقمه هو نفسه الظاهر لولي الأمر. والمسؤول يُسنَد بقواعد الإسناد، ولا يبقى الطلب بلا مالك.</p>
            </div>
        </div>
        <p class="sf-hint mt-2">الربط لا الإنشاء المزدوج: قبل إنشاء أي سجلّ تبحث اللوحة عن ولي أمرٍ وطفلٍ وفرصة بالسياق نفسه، فتُربط الطلب بالقائم ولا تُنشأ جهة اتصال ثانية. والبحث يحدث في اللوحة — ولا تُخبر هذه الشاشة ولي الأمر بوجود سجل سابق، فذلك كشف بيانات لا مبرر له.</p>
    </section>

    {{-- خمسة قرارات لم تُحسم بعد — تظهر بوسم صريح كي لا يُبنى عليها افتراض يصير واقعًا بالصمت --}}
    <section class="sf-card p-5">
        <b class="sf-card-title">ما لم تقرره اللوحة بعد — خمسة قرارات تسبق أول تقديم حقيقي</b>
        <ul class="mt-2 flex flex-col gap-1.5 list-none p-0 m-0 text-sm">
            @foreach ([
                'هوية ولي الأمر على المنصة: حساب دائم أم تحقق بالهاتف لهذا الطلب — المرجع يفصل دخول المؤسسات عن دخول ولي الأمر ولا يصف الثاني.',
                'نص إقرار الموافقة وإصداره، ومن يملك الإرسال نيابةً.',
                'رسوم التقديم إن وُجدت: تكامل الدفع قرار تنفيذ مستقل.',
                'المستندات: أتُطلب مع التقديم أم بطلب استكمال بعد المراجعة المبدئية.',
                'الصف الممتلئ: أيُغلق زر التقديم أم يبقى مفتوحًا والسعة تُفحص عند القرار.',
            ] as $pending)
                <li class="flex items-start gap-2"><span class="schools-blank shrink-0 mt-0.5">[ قرار معلق ]</span><span>{{ $pending }}</span></li>
            @endforeach
        </ul>
        <p class="sf-hint mt-2">هذه ليست نواقص شكل، بل قرارات سياسة — تظهر علامةً صريحة كي لا يُبنى عليها افتراض يصير واقعًا بالصمت.</p>
    </section>

    {{-- نموذج واحد، سطحان --}}
    <section class="sf-card p-5">
        <b class="sf-card-title">نموذج واحد، سطحان — الحقول واحدة، والعرض يتبع من يملأ</b>
        <div class="overflow-x-auto mt-2">
            <table class="sf-table min-w-[40rem]">
                <thead><tr><th>الوجه</th><th>تعبئة الموظف · M04 S02</th><th>تعبئة ولي الأمر · هذه الشاشة</th></tr></thead>
                <tbody>
                    <tr><td>التعريف</td><td>الأحد عشر حقلًا + حقول المؤسسة كلها</td><td>الأحد عشر حقلًا + حقول المؤسسة المرئية لولي الأمر فقط (4 من 4)</td></tr>
                    <tr><td>القيم المعروفة</td><td>تُجلب من ملف العميل ويظهر مصدرها «من ملف العميل»</td><td>لا تُجلب: لا ملف سابق في يد ولي الأمر. والمجهول يبقى فارغًا</td></tr>
                    <tr><td>الترتيب</td><td>إعداد الطلب ← بيانات الطالب ← ولي الأمر</td><td>السياق ← ولي الأمر ← الطفل ← أسئلة المؤسسة ← الإقرار · ولي الأمر يُعرَّف أولًا لأن هاتفه مفتاح الربط</td></tr>
                    <tr><td>العرض</td><td>صفحة واحدة طويلة لموظف يعرف النموذج ويقارن حقوله</td><td>خمس خطوات لمن يرى النموذج أول مرة، وكل خطوة سؤال واحد مفهوم</td></tr>
                    <tr><td>أول حفظ</td><td>العام الدراسي مطلوب قبله، ويُختار في الشاشة إعداده</td><td>العام محدَّد سلفًا من زر التقديم — فالحفظ مفتوح من أول لحظة</td></tr>
                    <tr><td>من يرسل</td><td>موظف بصلاحيته، ولا تُفترض موافقة ولي الأمر</td><td>ولي الأمر بنفسه، بإقرار يُحفظ وقته وإصدار نصه</td></tr>
                    <tr><td>الناتج</td><td>طلب مرتبط بفرصة قائمة في اللوحة</td><td>فرصة إن لزم + طلب، والمصدر «ملف المؤسسة» ونقطة التحويل «بدء تقديم»</td></tr>
                </tbody>
            </table>
        </div>
        <p class="sf-hint mt-2">والفرق كله في العرض والترتيب ومن يملك الإرسال. أما تعريف النموذج — أسماء الحقول وأنواعها وإلزامها — فواحد يملكه M11 S04 · سياسة القبول؛ وتغييره هناك يُنشئ إصدارًا جديدًا يظهر في السطحين معًا، ولا يجعل طلبًا قائمًا ناقصًا بصمت.</p>
        <p class="schools-src mt-1">هذه الشاشات في كانفاس لوحة المؤسسة، لا هنا: M04 S02 نموذج الموظف · M11 S04 سياسة القبول وحقولها · M06 S04 البرامج وحالة التقديم</p>
    </section>
</div>
@endsection
