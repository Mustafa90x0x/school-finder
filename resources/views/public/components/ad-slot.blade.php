@props(['slotName' => 'Native Ad 01', 'position' => '', 'ad' => null])
{{-- مواضع الإعلانات (§2.2): لا إعلان فوق الهيرو أو وحدة البحث، ولا تتجاوز الصفحة
     وحدتَين كبيرتَين. المحتوى من حملات المؤسسة المنشورة: داخل فترة طيرانها، بنوعها
     المُسنَد (حقل campaign_type — بلا نوع لا يُعرض الموضع)، والموقوف/المسوّد/
     المنتهي لا يُعرض. الفراغ يبقى وسمًا لا حملة مُخترعة. --}}
<section class="sf-card overflow-hidden" style="border-style: dashed;">
    <div class="bg-gray-100 border-b border-line px-4 py-2 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 flex-wrap">
            @if ($ad)
                <span class="sf-badge badge-purple">إعلان · Sponsored</span>
                <b class="sf-card-title">{{ $slotName }}</b>
            @else
                <span class="sf-badge badge-gray">موضع إعلان فارغ</span>
                <b class="sf-card-title">{{ $slotName }}</b>
            @endif
        </div>
        @if ($position)
            <span class="text-[0.688rem] text-muted shrink-0">الموضع: {{ $position }}</span>
        @endif
    </div>
    <div class="p-4 text-sm flex flex-col gap-2">
        @if ($ad)
            <b class="text-ink">{{ $ad['headline'] }}</b>
            <p class="leading-relaxed">{{ $ad['body'] }}</p>
            <div class="flex flex-wrap items-center gap-1.5 text-[0.688rem] text-muted">
                <span class="sf-pill">{{ $ad['type'] }}</span>
                <span class="sf-pill">{{ $ad['window'] }}</span>
                <span>— من حملة «{{ $ad['name'] }}» المنشورة (M07)</span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 pt-1">
                <span class="sf-btn sf-btn-primary sf-btn-sm opacity-60 cursor-not-allowed">{{ $ad['cta'] }}</span>
                <span class="text-[0.688rem] text-muted">{{ $ad['landing'] }}</span>
            </div>
            <p class="sf-hint">{{ config('sfpublic.ads.owner') }}</p>
        @else
            <p class="text-xs text-muted leading-relaxed">
                §2.2: يُملأ هذا الموضع من حملات المؤسسة المنشورة — داخل فترة طيرانها وبنوعٍ مُسنَد من
                مجاله المقفول: فلا يُعرض موضع بحملة موقوفة أو منتهية أو مسوّدة أو مجهولة النوع،
                ولا إعلان فوق الهيرو أو وحدة البحث.
                @if (config('sfpublic.ads.home.paused_note'))
                    {{ config('sfpublic.ads.home.paused_note') }}.
                @endif
            </p>
            <div class="flex flex-wrap items-center gap-1.5 pt-1">
                <span class="text-[0.688rem] text-muted shrink-0">أنواع الحملة (المجال المقفول):</span>
                @foreach (config('sfpublic.ad_types') as $type)
                    <span class="sf-pill">{{ $type }}</span>
                @endforeach
            </div>
        @endif
    </div>
</section>
