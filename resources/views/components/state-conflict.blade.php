@props([
    'title' => null,
    'hint' => null,
])

<div {{ $attributes->merge(['class' => 'sf-card border border-amber-200 rounded-xl mx-auto max-w-2xl my-8']) }}>
    <div class="flex flex-col items-center text-center px-6 py-8">
        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-amber-100 text-amber-700 mb-4">
            <x-icon name="flag" class="w-6 h-6" />
        </div>
        <h3 class="text-sm font-semibold font-display text-ink">{{ $title ?? __('messages.state.conflict_title') }}</h3>
        <p class="mt-1.5 max-w-md text-xs text-muted">{{ $hint ?? __('messages.state.conflict_hint') }}</p>
        <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
            {{ $slot }}
        </div>
    </div>
</div>