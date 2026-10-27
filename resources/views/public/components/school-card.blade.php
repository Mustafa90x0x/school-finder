@props(['r' => null])
{{-- بطاقة مؤسسة في نتائج البحث: أداة اكتشاف — الضغط عليها يفتح الملف لا صفحة تحويل،
     ولا «قدِّم الآن» في البطاقة (§1.3). المواضع الإعلانية تُعرض من مكوِّن ad-slot —
     لا بطاقة مؤسسة مُخترعة لحملة. --}}
@php
    $org = config('sfpublic.org');
@endphp
<article class="sf-card overflow-hidden">
    {{-- صورة الغلاف — من الوسائط المنشورة --}}
    <div class="schools-neutral schools-media-tile h-40 border-0 rounded-none border-b border-line relative">
        <div class="absolute inset-0 opacity-40" style="background-image:
          radial-gradient(circle at 25% 30%, transparent 26%, #E5E0D5 27%, #E5E0D5 33%, transparent 34%),
          radial-gradient(circle at 70% 75%, transparent 20%, #DAD4C6 21%, #DAD4C6 27%, transparent 28%);" aria-hidden="true"></div>
        <span class="absolute top-2 end-2 sf-badge badge-gray bidi-ltr">صورة الغلاف — من الوسائط المنشورة</span>
    </div>

    <div class="p-4 flex flex-col gap-3">
        <div class="flex items-start gap-3 min-w-0">
            <span class="schools-logo shrink-0" aria-hidden="true">{{ $org['initial'] }}</span>
            <div class="min-w-0">
                <h3 class="font-semibold text-ink leading-snug">{{ $r['carrier'] ?? '' }}</h3>
                <div class="flex items-baseline gap-1.5 flex-wrap mt-0.5 text-xs text-muted">
                    <a href="{{ route('schools.school') }}" class="font-medium text-ink hover:underline">مدرسة</a>
                    <span class="px-0.5">·</span>
                    <span>{{ $org['verified_badge'] ?? '[ غير موثَّقة ]' }}</span>
                </div>
            </div>
        </div>

        <div class="text-xs text-muted flex items-center gap-1.5 flex-wrap">
            <span>{{ $r['area'] ?? '' }}</span>
            <span class="px-0.5"></span>
            <span class="schools-blank">المسافة</span>
        </div>

        {{--<x-schools::rating rating="4.3" out="5" count="38" star-less="--}}
                <x-schools::rating />

        <div class="flex flex-wrap items-center gap-1.5">
            <span class="sf-badge badge-green"><span class="sf-dot"></span> التقديم مفتوح</span>
        </div>

        <div class="flex items-center justify-between gap-2 mt-1">
            <div class="flex gap-1.5">
                <button class="sf-btn sf-btn-secondary sf-btn-sm" type="button">احفظ</button>
                <button class="sf-btn sf-btn-secondary sf-btn-sm" type="button">قارن</button>
            </div>
            <a href="{{ route('schools.school') }}" class="sf-btn sf-btn-primary sf-btn-sm">افتح الملف</a>
        </div>

        <dl class="grid grid-cols-2 gap-3 mt-2 pt-3 border-t border-line text-xs">
            <div class="flex flex-col gap-0.5">
                <dt class="text-muted">البورد/المنهج</dt>
                <dd class="font-semibold">{{ $r['board'] ?? '' }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-muted">الرسوم تبدأ من</dt>
                <dd class="font-semibold">{{ $r['fee_from'] ?? '' }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-muted">المقاعد المتبقّية</dt>
                <dd class="font-semibold">{{ $r['seats'] ?? '' }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-muted">حالة التوفّر</dt>
                <dd class="font-semibold"><span class="schools-blank">غير منشورة</span> <span class="text-muted">— حقل منشور لم تُنشر قيمته (§4)</span></dd>
            </div>
            <div class="flex flex-col gap-0.5 col-span-2">
                <dt class="text-muted">المرحلة/الصف</dt>
                <dd class="font-semibold">{{ $r['stages'] ?? '' }}</dd>
            </div>
        </dl>
    </div>
</article>
