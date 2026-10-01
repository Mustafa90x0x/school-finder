@props([
    'title' => '',
    'subtitle' => null,
])

<div {{ $attributes->merge(['class' => 'px-4 lg:px-8 pt-6 pb-4 border-b border-line']) }}>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold font-display leading-7">{{ $title }}</h1>
            @if ($subtitle)
                <p class="text-sm text-muted mt-1">{{ $subtitle }}</p>
            @endif
        </div>
        @if (isset($actions))
            <div class="flex items-center gap-2 shrink-0">
                {{ $actions }}
            </div>
        @endif
    </div>
</div>