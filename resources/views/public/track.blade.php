@extends('public.layout')
@section('title', 'متابعة حالة الطلب — A-2026-0158')
@section('demo_note', 'واجهة ولي الأمر — خارج نطاق لوحة المؤسسة. حالات الطلب الثلاث ومستنداته وطلب الاستكمال كلها من التقديم والقبول (M04) — وتعرض الصفحة ما يخص ولي الأمر منها ولا تضيف حالة جديدة. والملاحظات الداخلية للمؤسسة لا تظهر فيها.')

@section('content')
<div class="max-w-5xl mx-auto px-4 py-6 flex flex-col gap-5">

    {{-- الصفحة تُعرض لولي الأمر وفّق قرار معلق: إثبات الملكية (حساب دائم أو تحقق بالهاتف ورقم الطلب) --}}
    <section class="sf-card p-4 flex items-center justify-between gap-3 flex-wrap" style="border-color: #F0DCB8; background-color: #FBEFD9;">
        <div class="text-sm">
            <b>الدخول إلى هذه الصفحة وإثبات ملكيتك للطلب — قرار لم يُحسم في اللوحة</b>
            <p class="text-xs mt-0.5" style="color: #7A3408;">حساب دائم أم تحقق بالهاتف ورقم الطلب؟ ما تحته مبني على أنك تحققت — ويُعرض بالوسم كي لا يُبنى عليه افتراض يصير واقعًا بالصمت.</p>
        </div>
        <span class="schools-blank shrink-0">[ قرار معلق ]</span>
    </section>

    <header>
        <h1 class="text-2xl font-bold">متابعة حالة الطلب</h1>
        <p class="text-sm text-muted mt-1">طلباتك: A-2026-0158 · A-2026-0176</p>
        <div class="sf-badge badge-primary mt-2">{{ config('sfpublic.track.ref') }}</div>
    </header>

    {{-- رأس الطلب --}}
    <section class="sf-card p-5">
        <div class="flex items-start justify-between gap-3 flex-wrap">
            <div>
                <b class="font-display text-lg">حالة الطلب {{ config('sfpublic.track.ref') }}</b>
                <p class="text-sm text-muted mt-1">{{ config('sfpublic.track.child') }} · KG2 · فرع مدينة نصر · {{ config('sfpublic.track.sent') }}</p>
            </div>
            {{-- الملاحظات الداخلية للمؤسسة لا تظهر هنا — والثلاثة منفصلة لا مرحلة واحدة --}}
            <span class="sf-badge badge-green"><span class="sf-dot"></span> معالجة الطلب: {{ config('sfpublic.track.processing') }}</span>
        </div>
    </section>

    {{-- ثلاثة محاور مستقلة لا مرحلة واحدة --}}
    <section class="sf-card p-5">
        <b class="sf-card-title">ثلاثة محاور مستقلة لا مرحلة واحدة</b>
        <p class="sf-hint mt-1">اكتمال معالجة الطلب لا يعني قرارًا، والقبول لا يعني مقعدًا مسجلًا. ولهذا تُعرض الثلاثة منفصلة — بدل شريط تقدم واحد يوهم بأن كل خطوة تقود تلقائيًا إلى التي بعدها.</p>
        <div class="grid gap-3 md:grid-cols-3 mt-3">
            <div class="sf-card p-4">
                <div class="flex items-center justify-between gap-2">
                    <b class="text-sm">المعالجة</b>
                    <span class="sf-badge badge-green">{{ config('sfpublic.track.processing') }}</span>
                </div>
                <div class="schools-axis-track mt-3"><span class="schools-axis-fill" style="width: 100%"></span></div>
                <p class="text-xs text-muted mt-2">ثماني حالات تصف مسار المستندات والتقييم داخل المؤسسة — عرض ما يخصكم منها.</p>
            </div>
            <div class="sf-card p-4">
                <div class="flex items-center justify-between gap-2">
                    <b class="text-sm">القرار</b>
                    <span class="sf-badge badge-green">{{ config('sfpublic.track.decision.state') }}</span>
                </div>
                <div class="schools-axis-track mt-3"><span class="schools-axis-fill" style="width: 100%"></span></div>
                <p class="text-xs text-muted mt-2">{{ config('sfpublic.track.decision.at') }} · {{ config('sfpublic.track.decision.valid_until') }} · استوفى متطلبات القبول المعلنة للصف والعام.</p>
            </div>
            <div class="sf-card p-4">
                <div class="flex items-center justify-between gap-2">
                    <b class="text-sm">التسجيل</b>
                    <span class="sf-badge badge-amber">{{ config('sfpublic.track.enrollment.state') }}</span>
                </div>
                <div class="schools-axis-track mt-3"><span class="schools-axis-fill" style="width: 60%"></span></div>
                <p class="text-xs text-muted mt-2">{{ config('sfpublic.track.enrollment.seat') }} — [ شروط القبول ومدة صلاحية العرض تُضبط من سياسة القبول (M11 S04) ]</p>
            </div>
        </div>
    </section>

    {{-- المستندات — استبدال مستند يحفظ إصداره السابق وسببه ولا يمحوه --}}
    <section class="sf-card p-5">
        <b class="sf-card-title">المستندات — ما رفعته وما اعتمدته المؤسسة</b>
        <p class="sf-hint mt-1">استبدال مستند يحفظ إصداره السابق وسببه، ولا يمحوه — فما اعتمدته المؤسسة يبقى في السجل حتى لو رفعت نسخة أحدث.</p>
        <div class="overflow-x-auto mt-2">
            <table class="sf-table min-w-[36rem]">
                <thead><tr><th>المستند</th><th>الإلزام</th><th>الرفع</th><th>المراجعة</th></tr></thead>
                <tbody>
                    @foreach (config('sfpublic.track.documents') as $doc)
                        <tr>
                            <td class="font-medium">{{ $doc['name'] }}</td>
                            <td class="text-muted">{{ $doc['mandatory'] }}</td>
                            <td><span class="sf-badge badge-green">{{ $doc['upload'] }}</span></td>
                            <td><span class="sf-badge {{ $doc['review'] === 'معتمد' ? 'badge-green' : 'badge-amber' }}">{{ $doc['review'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- ما حدث حتى الآن — أحداث يخصك منها --}}

    <section class="sf-card p-5">
        <b class="sf-card-title">ما حدث حتى الآن</b>
        <p class="sf-hint mt-1">يُعرض ما يخصك من أحداث الطلب — والملاحظات الداخلية للمؤسسة لا تظهر هنا ولا تُرسل إليك تلقائيًا.</p>
        <div class="schools-timeline mt-3 text-sm">
            @foreach (config('sfpublic.track.events') as $ev)
                <div class="schools-timeline-item">
                    <div class="flex items-baseline gap-2 flex-wrap">
                        <b>{{ $ev['text'] }}</b>
                        <span class="text-xs text-muted bidi-ltr" dir="rtl">{{ $ev['at'] }}</span>
                    </div>
                    <span class="text-xs text-muted">{{ $ev['note'] }}</span>
                </div>
            @endforeach
        </div>
    </section>

    {{-- المطلوب منك الآن --}}
    <section class="sf-card p-5" style="border-color: #DCE8DF; background-color: #F4FAF5;">
        <b class="sf-card-title" style="color: var(--color-green-700);">المطلوب منك الآن — {{ config('sfpublic.track.required_now.count') }} عنصرًا</b>
        <p class="text-sm mt-1">{{ config('sfpublic.track.required_now.label') }}</p>
        <p class="text-xs text-muted mt-1">{{ config('sfpublic.track.required_now.seat') }}</p>
        <div class="flex flex-wrap gap-2 mt-3">
            <button type="button" class="sf-btn sf-btn-primary">ارفع المطلوب</button>
            <button type="button" class="sf-btn sf-btn-secondary">تواصل مع المؤسسة</button>
        </div>
    </section>

    {{-- ما لا يحدث من هذه الصفحة --}}
    <section class="sf-card p-5">
        <b class="sf-card-title">ما لا يحدث من هذه الصفحة</b>
        <ul class="mt-2 flex flex-col gap-1.5 list-none p-0 m-0 text-sm">
            <li class="flex items-start gap-2"><span class="shrink-0">·</span> لا تُغيّر حالة الطلب ولا القرار من هنا: صفحة متابعة — القرار إجراء موثق داخل المؤسسة بصاحب صلاحيته.</li>
            <li class="flex items-start gap-2"><span class="shrink-0">·</span> سحب الطلب إجراء لك، ويُسجَّل بوقته وسببه — ولا يُحذف الطلب.</li>
            <li class="flex items-start gap-2"><span class="shrink-0">·</span> انتهاء صلاحية عرض القبول يُنهي حجز المقعد؛ والتمديد قرار المؤسسة لا قرارك.</li>
        </ul>
        <p class="sf-hint mt-2">[ هويتك على المنصة وكيف تثبت ملكيتك للطلب — قرار لم يُحسم بعد، ومنه يتحدد ما تراه هذه الصفحة دون تسجيل دخول ]</p>
        @php($t2 = config('sfpublic.track.decision'))
        <div class="sf-card p-4 mt-4 flex items-center justify-between gap-2 flex-wrap">
            <div class="flex items-center gap-2">
                <span class="sf-badge badge-green"><span class="sf-dot"></span> القرار · {{ $t2['state'] }}</span>
                <span class="text-xs text-muted">{{ $t2['at'] }} · {{ $t2['valid_until'] }}</span>
            </div>
            <span class="text-xs text-muted">استوفى متطلبات القبول المعلنة</span>
        </div>
    </section>
</div>
@endsection
