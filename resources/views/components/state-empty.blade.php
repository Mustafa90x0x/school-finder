@props([
    'title' => null,
    'hint' => null,
    'icon' => 'document',
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center px-6 py-14']) }}>
    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-primary-50 text-primary-600 mb-4">
        <x-icon :name="$icon" class="w-6 h-6" />
    </div>
    <h3 class="text-sm font-semibold font-display text-ink">{{ $title ?? __('messages.state.empty_title') }}</h3>
    <p class="mt-1.5 max-w-sm text-xs text-muted">{{ $hint ?? __('messages.state.empty_hint') }}</p>
    @if (isset($actions))
        <div class="mt-5 flex items-center gap-2">
            {{ $actions }}
        </div>
    @endif
</div>