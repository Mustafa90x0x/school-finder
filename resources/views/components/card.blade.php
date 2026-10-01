@props([
    'title' => null,
    'padding' => true,
])

<div {{ $attributes->merge(['class' => 'sf-card']) }}>
    @if ($title)
        <div class="flex items-center justify-between gap-3 px-5 pt-4 pb-3 border-b border-line">
            <div class="sf-card-title">{{ $title }}</div>
            @if (isset($actions))
                <div class="flex items-center gap-2">
                    {{ $actions }}
                </div>
            @endif
        </div>
    @elseif (isset($actions))
        <div class="flex items-center justify-between gap-3 px-5 pt-4 pb-3 border-b border-line">
            <div></div>
            <div class="flex items-center gap-2">
                {{ $actions }}
            </div>
        </div>
    @endif
    <div class="{{ $padding ? 'p-5' : '' }}">
        {{ $slot }}
    </div>
</div>