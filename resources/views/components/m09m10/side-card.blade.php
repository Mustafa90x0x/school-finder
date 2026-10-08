@props(['title' => null])
{{-- بطاقة جانبية (لوحة التصميم M09/M10: عمود 340px). --}}
<section {{ $attributes->merge(['class' => 'sf-card px-5 py-[18px]']) }}>
    @if ($title)
        <div class="flex items-center justify-between gap-3">
            <h2 class="font-display text-[15px] font-semibold text-ink">{{ $title }}</h2>
            @isset($action){{ $action }}@endisset
        </div>
    @endif
    {{ $slot }}
</section>
