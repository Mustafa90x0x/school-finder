@props([
        'rating' => config('sfpublic.org.rating'),
        'out' => config('sfpublic.org.rating_out', '5'),
        'count' => config('sfpublic.org.reviews_count', 0),
    'scope' => null,
])
{{-- التقييم — من المراجعات المنشورة فقط (M06 S09)، ونطاقه المؤسسة لا الفرع --}}
<span class="inline-flex items-center gap-1 flex-wrap text-xs text-ink" dir="rtl">
        @if ($rating)<span class="bidi-ltr tracking-[0.15em] text-amber-700">★★★★☆</span>
        <b class="font-display">{{ $rating }}</b>
        <span class="text-muted">من {{ $out }}</span>
        @else <span class="schools-blank">لا مراجعات منشورة بعد</span> @endif
    @if ($count)
        <span class="text-muted">· {{ $count }} مراجعة منشورة</span>
    @endif
    @if ($scope)
        <span class="text-muted">· نطاقها {{ $scope }}</span>
    @endif
</span>
