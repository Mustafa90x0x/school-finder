@extends('public.layout')
@section('title', 'محرّك الزرّ — مصفوفة R14 ومحرّر النشر')
@section('demo_note', 'بيئة اختبار موسومة — لا إنتاج. مدخلات هذه اللوحة بيانات اختبار لا بيانات مدرسة. وهي تستدعي CTA نفسَها التي تستدعيها بطاقة البروفايل وشريط الهاتف: مصفوفة R14 + محرِّر النشر يُري المنطق وهو يعمل — وكل قيمة فيها «قيمة محرِّر» لا قيمة نموذج.')

@section('content')
<div class="max-w-6xl mx-auto px-4 py-6 flex flex-col gap-5">
    <header>
        <h1 class="text-2xl font-bold">R14 · مصفوفة الإجراء الرئيسي</h1>
        <p class="text-sm text-muted mt-1">ثمانيةَ عشرَ مدخلًا تغطّي صفوفَ الجدول التسعة وفروعَها. وستةُ متغيّراتٍ مستقلّة لا متغيّرٌ واحد.</p>
    </header>

    {{-- ===================== مصفوفة R14 (18 مدخلًا) ===================== --}}
    <section class="sf-card overflow-hidden">
        <div class="bg-[#FAF8F4] border-b border-line px-4 py-2.5">
            <b class="sf-card-title">حالات R14 — ثمانيةَ عشرَ مدخلًا (كامل التصميم)</b>
        </div>
        <div class="overflow-x-auto">
            <table class="sf-table min-w-[40rem]">
                <thead><tr><th>المدخل</th><th>الحالة</th><th>الزرّ الناتج</th><th>حالة الزر</th></tr></thead>
                <tbody>
                    @foreach (config('sfpublic.r14_matrix') as $row)
                        <tr>
                            <td class="schools-src" dir="ltr">{{ $row['id'] }}</td>
                            <td class="font-medium">{{ $row['case'] }}</td>
                            <td>{{ $row['cta'] }}</td>
                            <td><span class="sf-badge {{ $row['enabled'] ? 'badge-green' : 'badge-amber' }}">{{ $row['enabled'] ? 'مفعّل' : 'معطّل' }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- المدخلات الست + حالة R14-1 المطابقة (من التصميم) --}}
    <section class="grid gap-3 lg:grid-cols-2 items-start">
        <div class="sf-card overflow-hidden">
            <div class="bg-[#FAF8F4] border-b border-line px-4 py-2.5"><b class="sf-card-title">المدخلات الست</b></div>
            <div class="p-4 text-sm">
                <pre class="text-[0.75rem] leading-6 font-mono text-ink bg-[#FAF8F4] rounded-xl p-3 bidi-ltr" dir="ltr">personal  = submitted
ctxReady  = true
admission = open
online    = true
seats     = available
waitlist  = null

alertSvc  = true
openPolicy = false
canSee    = true</pre>
            </div>
        </div>
        <div class="sf-card p-4 flex flex-col gap-2" style="border-color: #E5DBE2;">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <b class="sf-card-title" dir="ltr">R14-1</b>
                <span class="sf-btn sf-btn-primary sf-btn-sm">تابع طلبك</span>
                <span class="sf-badge badge-green">مفعّل</span>
            </div>
            <p class="text-sm">طلب مُرسَل لنفس الطفل والسياق.</p>
            <p class="text-sm text-muted leading-relaxed">يوجد طلبٌ مُرسَل لهذا الطفل في هذا السياق. ولا يُنشأ له نسخةٌ ثانية.</p>
            <p class="sf-hint">المفتاح: track · مفعّل · ثانوي: visit · ask</p>
        </div>
    </section>

    {{-- ===================== §5 · ملف المؤسسة — ملف ديناميكي ===================== --}}
    <header class="pt-4">
        <h2 class="text-xl font-bold">§5 · ملف المؤسسة — ملف «يتغذّى من لوحة المؤسسة ويغيّر المصطلحات والتبويبات والـCTA حسب النوع»</h2>
    </header>
    <div class="sf-card p-4 flex flex-col gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="schools-grade-chip is-on">مدرسة</button>
            <button type="button" class="schools-grade-chip opacity-60" title="لا حضانة في النموذج">حضانة</button>
            <button type="button" class="schools-grade-chip opacity-60" title="لا أكاديمية في النموذج">أكاديمية</button>
        </div>
        <p class="sf-hint">التبويبات والمفردات تتبدّل بالنوع، والزرُّ ناتجُ مصفوفة الحالة × التوفّر — اشتقاقًا على المقاعد الحقيقية لا كتابةً.</p>
    </section>

    {{-- §5.2 · التبويبات تتبدّل بالنوع --}}
    <section class="sf-card p-4 flex flex-col gap-2">
        <b class="sf-card-title">§5.2 · التبويبات تتبدّل بالنوع</b>
        <p class="sf-hint">ثمانية تبويبات، وثلاثةٌ منها يتغيّر اسمها لا ترتيبها: المناهج ← البرامج والفئات العمرية ← البرامج والدورات · المقاعد والرسوم ← الأماكن والرسوم · القبول ← التسجيل.</p>
        <div class="flex gap-1 overflow-x-auto flex-wrap">
            @foreach (['نظرة عامة', 'المناهج', 'الأنشطة', 'المقاعد والرسوم', 'المرافق', 'القبول', 'التقييمات', 'الأسئلة الشائعة'] as $tab)
                <span class="schools-subtab {{ $loop->first ? 'is-active' : '' }}">{{ $tab }}</span>
            @endforeach
        </div>
        <p class="sf-hint">التبويب المفتوح: «نظرة عامة». والمواصفة تسمّي لكل نوعٍ مفرداته، فلا يُقال «المقاعد» لحضانةٍ ولا «المناهج» لأكاديمية.</p>
        <div class="schools-divider pt-3 grid gap-2 sm:grid-cols-2">
            <div class="schools-fact"><dt>وحدة التوفّر</dt><dd>الصف — قيم الوحدة في التصنيف: KG1 · KG2 · … · الصف الأول</dd></div>
            <div class="schools-fact"><dt>وحدة التسعير</dt><dd>سنوي</dd></div>
        </div>
    </section>

    {{-- §5.3 · ما يُقاس ومفتاح سياقه --}}
    <section class="sf-card overflow-hidden">
        <div class="p-4 pb-2">
            <b class="sf-card-title">§5.3 · ما يُقاس ومفتاح سياقه</b>
            <p class="sf-hint mt-1">و«التوفّر» حالةٌ منشورةٌ بمجالٍ مقفول — متاح · محدود · مكتمل · قائمة انتظار — لا رقمٌ يُقاس بعتبة. والمقاعد المتبقّية رقمٌ منفصل يُعرض بوصفه رقمًا.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="sf-table min-w-[42rem]">
                <thead><tr><th>النوع</th><th>ما الذي نقيسه</th><th>مفتاح السياق</th><th>حالة النموذج</th></tr></thead>
                <tbody>
                    @foreach (config('sfpublic.availability_scope') as $s)
                        <tr>
                            <td class="font-medium">{{ $s['type'] }}</td>
                            <td>{{ $s['measure'] }}</td>
                            <td>{{ $s['key'] }}</td>
                            <td class="text-muted text-xs leading-relaxed">{{ $s['state'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-line">
            <b class="text-sm">العتبة الآلية إعدادٌ لا قاعدة.</b>
            <p class="text-sm text-muted mt-1 leading-relaxed">حين يُفعَّل، الحالة منشورةٌ يدويًّا أو غير منشورة. وحالتها اليوم: معطّلة، ومالكها «الإعدادات · السعة والمقاعد». فلا سطر في هذا السطح يحوّل رقمَ مقاعدٍ إلى كلمة «محدود».</p>
        </div>
    </section>

    {{-- ===================== §6 · الأفعال المشتركة وزرّ التسجيل الأساسي ===================== --}}
    <header class="pt-4">
        <h2 class="text-xl font-bold">§6 · الأفعال المشتركة وزرّ التسجيل الأساسي</h2>
        <p class="text-sm text-muted mt-1">أربعة أفعال لا تتغيّر، واثنان يتغيّر اسمهما بالنوع. ونصُّ الزرّ الأساسي ناتجُ المحرّك أدناه لا كتابةٌ يدوية.</p>
    </header>
    <div class="sf-card p-4">
        <div class="flex flex-wrap gap-1.5">
            @foreach (['قدم الآن', 'احجز زيارة', 'أرسل استفسارًا', 'احفظ', 'قارن'] as $action)
                <span class="sf-chip">{{ $action }}</span>
            @endforeach
        </div>
        <p class="sf-hint mt-2">الزرُّ هنا ناتجُ المحرّك أدناه: نصُّه وحالته وسببه تتبدّل بالمفاتيح والحقول المنشورة، ولا يُكتب يدويًّا.</p>
    </div>

    {{-- ===================== محرّك الزرّ — اشتقاق من الحقول المنشورة ===================== --}}
    <section class="sf-card p-5" x-data="{
        availability: 'uns', waitlist: 'uns', regOpen: 'uns', online: 'uns',
        ctxReady: false, personal: 'none',
        get label () { return this.online === 'off' ? 'تواصل مع المؤسسة' : (!this.ctxReady ? 'حدّد الصف لمعرفة خيارات التقديم' : this.availability === 'full' ? (this.waitlist === 'on' ? 'انضم لقائمة الانتظار' : 'تابع توفّر الأماكن') : 'قدّم الآن') }
    }">
        <b class="sf-card-title">محرّك الزرّ — اشتقاقٌ من الحقول المنشورة</b>
        <p class="sf-hint mt-1">مفاتيح السياق على اليمين، وقيمُ النشر في المحرّر البنفسجي. وحالة اللوحة الساكنة — كلُّ شيءٍ «لم يُنشر» — هي حقيقة النموذج.</p>

        <div class="grid gap-4 md:grid-cols-2 mt-3">
            <dl class="flex flex-col gap-2 text-sm">
                <div class="schools-fact"><dt>العام الدراسي</dt><dd class="flex flex-wrap gap-1.5"><button type="button" class="schools-grade-chip is-on">2026–2027</button><button type="button" class="schools-grade-chip">2027–2028</button></dd></div>
                <div class="schools-fact"><dt>الفرع</dt><dd class="flex flex-wrap gap-1.5"><button type="button" class="schools-grade-chip is-on">مدينة نصر</button><button type="button" class="schools-grade-chip">التجمع</button></dd></div>
                <div class="schools-fact"><dt>الصف</dt><dd>
                    <button type="button" class="schools-grade-chip" @click="ctxReady = !ctxReady" :class="ctxReady && 'is-on'">KG1 — أختر/أزل</button>
                    @foreach (config('sfpublic.grades') as $g)
                        @if (! str_starts_with($g, 'KG1'))
                            <span class="sf-pill ms-1 mb-1">{{ $g }}</span>
                        @endif
                    @endforeach
                </dd></div>
                <div class="schools-fact"><dt>طلب شخصي لنفس السياق</dt><dd class="flex flex-wrap gap-1.5">
                    <button type="button" class="schools-grade-chip" @click="personal = 'submitted'">مُرسَل</button>
                    <button type="button" class="schools-grade-chip" @click="personal = 'none'">لا يوجد</button>
                </dd></div>
            </dl>

            <div class="flex flex-col gap-2.5">
                <div>
                    <span class="sf-label">availability — حالة التوفّر</span>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" class="schools-grade-chip" :class="availability === 'uns' && 'is-on'" @click="availability = 'uns'">لم تُنشر</button>
                        <button type="button" class="schools-grade-chip" :class="availability === 'ok' && 'is-on'" @click="availability = 'ok'">متاح</button>
                        <button type="button" class="schools-grade-chip" :class="availability === 'low' && 'is-on'" @click="availability = 'low'">محدود</button>
                        <button type="button" class="schools-grade-chip" :class="availability === 'full' && 'is-on'" @click="availability = 'full'">مكتمل</button>
                    </div>
                </div>
                <div>
                    <span class="sf-label">waitlist_enabled — قائمة الانتظار</span>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" class="schools-grade-chip" :class="waitlist === 'uns' && 'is-on'" @click="waitlist = 'uns'">لم يُنشر</button>
                        <button type="button" class="schools-grade-chip" :class="waitlist === 'on' && 'is-on'" @click="waitlist = 'on'">مفعّلة</button>
                        <button type="button" class="schools-grade-chip" :class="waitlist === 'off' && 'is-on'" @click="waitlist = 'off'">معطّلة</button>
                    </div>
                </div>
                <div>
                    <span class="sf-label">registration_open_at — تاريخ فتح التسجيل المخطَّط</span>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" class="schools-grade-chip" :class="regOpen === 'uns' && 'is-on'" @click="regOpen = 'uns'">لم يُنشر</button>
                        <button type="button" class="schools-grade-chip" :class="regOpen === 'on' && 'is-on'" @click="regOpen = 'on'">1 مارس 2027</button>
                    </div>
                </div>
                <div>
                    <span class="sf-label">online_application_enabled — التقديم الإلكتروني</span>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" class="schools-grade-chip" :class="online === 'uns' && 'is-on'" @click="online = 'uns'">لم يُنشر</button>
                        <button type="button" class="schools-grade-chip" :class="online === 'on' && 'is-on'" @click="online = 'on'">مُمكَّن</button>
                        <button type="button" class="schools-grade-chip" :class="online === 'off' && 'is-on'" @click="online = 'off'">معطّل</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- الزرّ الناتج ونطاقه --}}
        <div class="schools-divider mt-4 flex items-center gap-3 flex-wrap">
            <span class="sf-btn sf-btn-primary sf-btn-lg" x-text="label"></span>
            <span class="sf-hint">[ قيمة محرّر لا قيمة نموذج — المفتاح: track · مفعّل · ثانوي: visit · ask ]</span>
            <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="availability='uns'; waitlist='uns'; regOpen='uns'; online='uns'; ctxReady=false; personal='none'">أعِد الكل إلى «لم يُنشر»</button>
        </div>

        <div class="sf-card p-4 mt-4 flex flex-col gap-2" style="border-color: #E5DBE2;">
            <b class="text-sm">الناتج لـ KG1 · فرع مدينة نصر · 2026–2027: <span class="sf-badge badge-green" style="vertical-align: middle">مفتوح</span> <span class="sf-hint">شارة التوفّر مخفيّة — لا حالة منشورة (§4)</span></b>
            <p class="text-sm leading-relaxed">الشروط الثلاثة متحققة: الصف معروض في فرع مدينة نصر، والبرنامج يفتح تقديمًا، وسياسة القبول معتمدة. وفترة الفرع 1 أغسطس – 15 أكتوبر. وحالة التوفّر غير منشورة، فشارتها تُخفى ولا تُخمَّن (§4) — والتسجيل مفتوحٌ فلا يُمنع الزرّ بمجهول.</p>
            <p class="sf-hint">الصفّ المستخدَم من §6.2: مفتوح × (التوفّر غير منشور) ← زرّ التسجيل، بلا شارة توفّر.</p>
        </div>

        {{-- مصدر القيم — النموذج وحده --}}
        <div class="sf-card overflow-hidden mt-3">
            <div class="bg-[#FAF8F4] border-b border-line px-4 py-2.5"><b class="sf-card-title">مصدر القيم: النموذج وحده — لا قيمة منشورة في الحقول الأربعة</b></div>
            <dl class="p-4 grid gap-2 sm:grid-cols-3 text-sm">
                @foreach ([
                    ['معروض في هذا الفرع', 'نعم — من شاشة الفروع'],
                    ['سياسة القبول لهذا العام', 'معتمدة — الإصدار النافذ'],
                    ['فترة التقديم', '1 أغسطس – 15 أكتوبر'],
                    ['المقاعد المتبقّية (رقم منفصل)', '30 / سعة 11 / مستخدم 19 متبقّي'],
                    ['حالة التوفّر المنشورة', 'لم تُنشر'],
                    ['قائمة الانتظار', 'لم يُنشر'],
                    ['تاريخ فتح التسجيل', 'لم يُنشر'],
                    ['التقديم الإلكتروني', 'لم يُنشر'],
                ] as $row)
                    <div class="schools-fact"><dt>{{ $row[0] }}</dt><dd>{{ $row[1] }}</dd></div>
                @endforeach
            </dl>
            <p class="px-4 pb-4 sf-hint">النموذج لم ينشر أيًّا من هذه الحقول. وهي هنا ليُرى المنطق وهو يعمل، ولا تُحسَب بيانات: كلُّ ما يسقط من الاشتقاق يُكتب مصدرُه «محرّر».</p>
        </div>

        <p class="sf-hint mt-3">وترتيب الأولوية مقفول: التقديم الإلكتروني يعلو على الكل (معطّلًا فلا طلب إلكتروني ولو كان مفتوحًا ومتاحًا) · ثم شرط عرض الصف في الفرع · ثم السياسة والتاريخ · ثم التوفّر (§6.2).</p>
    </section>

    {{-- ===================== §6.2 · مصفوفة الحالة × التوفّر (مقفولة) ===================== --}}
    <section class="sf-card overflow-hidden">
        <div class="p-4 pb-2">
            <b class="sf-card-title">§6.2 · مصفوفة الحالة × التوفّر (مقفولة)</b>
            <p class="sf-hint mt-1">ستةُ صفوفٍ، وكلُّ صفٍّ منفَّذٌ في المحرّك ومربوطٌ بالحقل المنشور الذي يقوده. وما ينقص اليوم قيمةُ الحقل لا قاعدتُه — فأوّلُ قيمةٍ تنشرها المؤسسة تُشغّل صفَّها بلا سطرٍ جديد.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="sf-table min-w-[52rem]">
                <thead><tr><th>حالة التسجيل</th><th>التوفّر</th><th>الزرّ</th><th>السلوك</th><th>الحقل القائد</th><th>المنطق</th></tr></thead>
                <tbody>
                    @foreach (config('sfpublic.button_matrix') as $row)
                        <tr>
                            <td class="font-medium">{{ $row['state'] }}</td>
                            <td>{{ $row['avail'] }}</td>
                            <td>{{ $row['cta'] }}</td>
                            <td class="text-muted">{{ $row['behavior'] }}</td>
                            <td class="schools-src">{{ $row['lead'] }}</td>
                            <td><span class="sf-badge badge-green">{{ $row['logic'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- ===================== §6.1 · استفسار بلا حساب ===================== --}}
    <section class="sf-card p-5 max-w-2xl">
        <b class="sf-card-title">§6.1 · استفسار بلا حساب</b>
        <p class="sf-hint mt-1">حدٌّ أدنى من بيانات التواصل: الاسم + الهاتف أو البريد + الرسالة. ويُنشأ منه عميلٌ للمؤسسة مصدره «ملف المؤسسة»، ويُعرَض إنشاء الحساب بعد الإرسال خيارًا — لا جدارَ تسجيلٍ قبله.</p>
        <div class="mt-3 flex flex-col gap-2">
            <input type="text" class="sf-input" placeholder="الاسم" aria-label="الاسم">
            <input type="text" class="sf-input" placeholder="الهاتف أو البريد" aria-label="الهاتف أو البريد">
            <textarea class="sf-input" rows="3" placeholder="الرسالة" aria-label="الرسالة"></textarea>
            <button type="button" class="sf-btn sf-btn-primary self-start" disabled>أرسل الاستفسار</button>
            <p class="sf-hint">ينقص: الاسم · الهاتف أو البريد · الرسالة</p>
        </div>
        <p class="sf-hint mt-2">ولا يُطلب هنا رقم طلبٍ ولا بيانُ طفل: الاستفسار ليس تقديمًا، وخلطهما يجعل الاستفسار بوابةَ تسجيلٍ مُقنَّعة.</p>
    </section>

    {{-- ===================== §5.4 · قاعدة بيانات واحدة — ولكل سطرٍ مالك ===================== --}}
    <section class="sf-card overflow-hidden">
        <div class="p-4 pb-2">
            <b class="sf-card-title">§5.4 · قاعدة بيانات واحدة — ولكل سطرٍ مالك</b>
            <p class="sf-hint mt-1">«لا يتم اختراع أي Availability أو Fee أو Status غير منشور». والمنشور اليوم الإصدار 7 · 12 سبتمبر 2026، وما بعده مسودةٌ لا يراها ولي الأمر. وتاريخ النموذج 19 سبتمبر 2026 بلا تغيير.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="sf-table min-w-[42rem]">
                <thead><tr><th>الحقول على الملف العام</th><th>الشاشة المالكة</th><th>القيد</th></tr></thead>
                <tbody>
                    @foreach (config('sfpublic.field_owners') as $row)
                        <tr>
                            <td class="font-medium">{{ $row['field'] }}</td>
                            <td>{{ $row['public'] }}</td>
                            <td class="text-muted">{{ $row['owner'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-line text-sm leading-relaxed">
            <b>الترتيب العضوي بلا إبراز.</b>
            <p class="text-muted mt-1">الإعلان الممول منفصلٌ تمامًا عن العضويّ وعن المطابقة، ولا سياسة إبرازٍ عضويّ تُضاف الآن. والترتيب العضوي ودرجة المطابقة لهما مواصفةٌ مستقلّة لاحقًا. ولا سياسة إبرازٍ عضويّ في هذا السطح ولا في البحث.</p>
        </div>
    </section>
</div>
@endsection
