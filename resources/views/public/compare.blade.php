@extends('public.layout')
@php($bKeys = config('sfpublic.branch_keys'))
@section('title', 'المقارنة الكاملة')
@section('demo_note', '§3.3 — سبعة صفوفٍ تتبدَّل أسماؤها بالنوع، وفتحُ المقارنة متاحٌ للضيف، والحفظ يحتاج حسابًا.')

@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    {{-- مبدّل النوع أعلى الصفحة — المقارنة داخل النوع الواحد فقط (§3.2) --}}
    <div class="sf-card p-4 flex flex-col gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="schools-grade-chip is-on">مدرسة</button>
            <button type="button" class="schools-grade-chip opacity-60" title="لا حضانة في النموذج">حضانة</button>
            <button type="button" class="schools-grade-chip opacity-60" title="لا أكاديمية في النموذج">أكاديمية</button>
            <span class="sf-hint">المقارنة متاحة بين مؤسسات من نفس النوع — ولا تُخلط مدرسة بحضانة أو أكاديمية لأن معايير المقارنة مختلفة (§3.2). فاختلاف الأسماء بالتبديل: «المقاعد والأماكن» و«القبول والتسجيل».</span>
        </div>
        <div class="flex items-baseline justify-between gap-3 flex-wrap">
                        <h1 class="text-2xl font-bold">المقارنة ({{ min(2, count($bKeys)) }})</h1>
            <p class="sf-hint">فتحُ المقارنة الآن متاحٌ بلا حساب (§7)، و<a class="text-ink underline" href="#">حفظُها</a> يحتاج حسابًا — لأن المحفوظ يلزمه مكانٌ يعود إليه صاحبه.</p>
        </div>
    </div>

    {{-- أعمدة المقارنة: عمودان + مكان الثالثة --}}
    <div class="grid md:grid-cols-3 gap-3 mt-4">
        <div class="sf-card p-4 flex items-start gap-3">
            <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm ms-auto" title="إزالة من المقارنة">✕</button>
            <div class="min-w-0">
                                <b class="block font-display">{{ config('sfpublic.org.name_ar') }} — {{ config('sfpublic.default_branch.name') }}</b>
                                <span class="text-xs text-muted">{{ config('sfpublic.default_branch.location') }}</span>
            </div>
        </div>
        <div class="sf-card p-4 flex items-start gap-3">
            <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm ms-auto" title="إزالة من المقارنة">✕</button>
            <div class="min-w-0">
                                <b class="block font-display">{{ config('sfpublic.org.name_ar') }} — {{ config('sfpublic.other_branch.name') }}</b>
                                <span class="text-xs text-muted">{{ config('sfpublic.other_branch.location') }}</span>
            </div>
        </div>
        {{-- الحد ثلاثة (§3.2): «أضف ثالثة (الحد ٣)» — وما لا يمكن إضافته يقول لماذا --}}
        <div class="sf-card p-4 border-dashed flex items-center justify-between gap-3" style="border-style: dashed;">
            <div>
                <b class="block text-sm">أضف ثالثة (الحد ٣)</b>
                <span class="text-xs text-muted">أضف من البحث — لقائمة نتائج ستفتح الملف ويعرض زرها «أضف للمقارنة»</span>
            </div>
            <a href="{{ route('schools.search') }}" class="sf-btn sf-btn-secondary sf-btn-sm shrink-0">أضف من البحث</a>
        </div>
    </div>

    {{-- سياق الصف: المقاعد تُقاس بالصف لا بالمؤسسة (§5.3) --}}
    <section class="sf-card p-4 mt-4">
        <b class="sf-card-title">سياق الصف — لأن المقاعد تُقاس بالصف لا بالمؤسسة (§5.3)</b>
        <div class="flex flex-wrap gap-1.5 mt-2">
            @foreach (config('sfpublic.grades') as $g)
                <button type="button" class="{{ $loop->first ? 'schools-grade-chip is-on' : 'schools-grade-chip' }}">{{ $g }}</button>
            @endforeach
        </div>
        <p class="sf-hint mt-1">اختيار الصف يبدّل صفّي الرسوم والمقاعد إلى قيم ذلك الصف والعام المختار من الفلاتر المتقدّمة.</p>
    </section>

    {{-- جدول المقارنة الكامل — 7 صفوف، وزرّ الإخفاء أي «إظهار الاختلافات فقط» --}}
    <section class="sf-card mt-4" aria-labelledby="cmp-table" x-data="{ hideEqual: false }">
        <div class="p-4 flex items-center justify-between gap-3 flex-wrap border-b border-line">
            <h2 id="cmp-table" class="sf-card-title">جدول المقارنة الكامل — 7 صفوف</h2>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" class="rounded" x-model="hideEqual">
                إظهار الاختلافات فقط
                <span class="sf-hint">(7 صفوف، منها 3 صفوف متساوية — والمفتاح يُخفي المتساوي لا يُلوّنه)</span>
            </label>
        </div>
        <div class="overflow-x-auto">
            <table class="sf-table min-w-[44rem]">
                <thead>
                                        <tr><th class="w-40">الصف</th><th>{{ config('sfpublic.org.name_ar') }} — {{ config('sfpublic.default_branch.name') }}</th><th>{{ config('sfpublic.org.name_ar') }} — {{ config('sfpublic.other_branch.name') }}</th></tr>
                </thead>
                <tbody>
                    @foreach (config('sfpublic.compare') as $row)
                                                <tr x-show="!hideEqual || {{ (int) ($row[$bKeys[0]] !== $row[$bKeys[1]]) }}" style="{{ $row[$bKeys[0]] === $row[$bKeys[1]] ? '' : 'background-color:#FAF8F4;' }}">
                            <td class="font-medium">{{ $row['row'] }}</td>
                                                        <td>{{ $row[$bKeys[0]] }}</td>
                                                        <td>{{ $row[$bKeys[1]] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-line">
            <b class="sf-card-title">الصفوف المتساوية بين العمودين</b>
            <div class="flex flex-wrap gap-1.5 mt-2">
                <span class="sf-pill">البورد/المنهج: وطني لغات — متساوٍ</span>
                                @if (config('sfpublic.org.rating'))<span class="sf-pill">التقييم: {{ config('sfpublic.org.rating') }} · {{ config('sfpublic.org.reviews_count') }} مراجعة — متساوٍ (نطاق المؤسسة)</span>@endif
                <span class="sf-pill">المسافة: لا إحداثيات منشورة لكلا الفرعين</span>
            </div>
            <div class="schools-divider mt-3">
                <a href="{{ route('schools.compare') }}" class="sf-btn sf-btn-primary mt-2">احفظ المقارنة</a>
                <p class="sf-hint mt-2">الحفظ يحتاج حسابًا — المحفوظ مكان يعود إليه صاحبه. وقيمة غير منشورة في جدول تُقرأ «غير منشورة» لا «صفر».</p>
            </div>
        </div>
    </section>

    {{-- الخلايا الرمادية دلالاتها المعلنة — ولا إعلان داخل جدول المقارنة (§2.3) --}}
    <section class="sf-card p-4 mt-4">
        <div class="text-[0.688rem] text-muted leading-relaxed flex flex-col gap-1.5">
            <span>المعروض 7 من 7 صفوف. والخلايا الرمادية قيم غير منشورة — المسافة تحتاج إحداثيات لم تُنشر، وحالة التوفّر حقل منشور بلا قيمة، والمتبقّي من المقاعد رقم منشور يُعرض بوصفه رقمًا لا حالة.</span>
            <b>لا إعلان داخل جدول المقارنة — §2.3</b>
            <span>هذا السطح خالٍ من المواضع الممولة عن قصد: الجدول لحظة مقارنة لا موضع بيع — وموضعا الرئيسية والبحث الإعلانيُّان لا يمتدّان إلى هنا.</span>
        </div>
    </section>
</div>
@endsection
