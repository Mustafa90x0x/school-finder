@props([
    'rows' => 4,
])

<div {{ $attributes->merge(['class' => 'space-y-3']) }} role="status" aria-busy="true">
    <span class="sr-only">{{ __('messages.state.loading') }}</span>
    <div class="flex items-center gap-3">
        <div class="sf-skeleton h-10 w-10 rounded-full shrink-0"></div>
        <div class="flex-1">
            <x-skeleton :lines="1" height="h-3.5" />
        </div>
    </div>
    @for ($i = 0; $i < $rows; $i++)
        <x-skeleton :lines="2" height="h-3.5" />
    @endfor
</div>