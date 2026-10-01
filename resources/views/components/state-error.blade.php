@props([
    'title' => null,
    'hint' => null,
    'lastAttempt' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center px-6 py-14']) }}>
    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-red-100 text-red-500 mb-4">
        <x-icon name="alert" class="w-6 h-6" />
    </div>
    <h3 class="text-sm font-semibold font-display text-ink">{{ $title ?? __('messages.state.error_title') }}</h3>
    <p class="mt-1.5 max-w-md text-xs text-muted">{{ $hint ?? __('messages.state.error_hint') }}</p>
    @if ($lastAttempt)
        <p class="mt-2 text-[10px] text-muted">
            {{ __('messages.state.error_last_attempt') }}
            <span class="bidi-ltr font-medium">{{ $lastAttempt }}</span>
        </p>
    @endif
    @if (isset($actions))
        <div class="mt-5 flex items-center gap-2">
            {{ $actions }}
        </div>
    @endif
</div>