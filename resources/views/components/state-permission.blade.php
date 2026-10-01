@props([
    'title' => null,
    'hint' => null,
    'requiredPermission' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center px-6 py-16']) }}>
    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-muted mb-4">
        <x-icon name="shield" class="w-6 h-6" />
    </div>
    <h3 class="text-sm font-semibold font-display text-ink">{{ $title ?? __('messages.state.permission_title') }}</h3>
    <p class="mt-1.5 max-w-md text-xs text-muted">{{ $hint ?? __('messages.state.permission_hint') }}</p>
    @if ($requiredPermission)
        <p class="mt-2 text-[10px] text-muted">
            <span class="font-semibold">{{ __('messages.common.required') }}:</span>
            <span class="bidi-ltr">{{ $requiredPermission }}</span>
        </p>
    @endif
    @if (isset($actions))
        <div class="mt-5 flex items-center gap-2">
            {{ $actions }}
        </div>
    @endif
</div>