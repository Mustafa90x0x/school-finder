{{-- رأس بطاقة ملف الطلب: $title · $sub (اختياري) · $actionHtml (اختياري) --}}
<div class="flex items-start justify-between gap-3 px-5 py-4 border-b border-line">
    <div>
        <h2 class="text-lg font-semibold font-display text-ink">{{ $title }}</h2>
        @if (! empty($sub))
            <p class="mt-0.5 text-xs text-muted">{{ $sub }}</p>
        @endif
    </div>
    {!! $actionHtml ?? '' !!}
</div>
