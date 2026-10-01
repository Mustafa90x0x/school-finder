@php
    $hasNumbers = collect($schema[$group] ?? [])->contains(fn ($f) => $f['type'] === 'number');
    $groupLabel = __('messages.settings.tabs.' . $group);
@endphp

<x-card :title="$groupLabel">
    <div class="space-y-4">
        <p class="text-xs text-muted">{{ __('messages.settings.hints.' . $group) }}</p>
        @if ($hasNumbers)
            <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">{{ __('messages.settings.number_rule_hint') }}</p>
        @endif

        @if ($errors->has('settings_form'))
            <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700">{{ $errors->first('settings_form') }}</div>
        @endif

        <form method="POST" action="{{ route('settings.update', $group) }}" class="space-y-4">
            @csrf
            @method('PATCH')

            @include('settings.tabs._fields', ['group' => $group])

            @if ($canManage)
                <div class="flex justify-end">
                    <button type="submit" class="sf-btn sf-btn-primary">
                        <x-icon name="check" class="w-4 h-4" />
                        {{ __('messages.settings.save_group') }}
                    </button>
                </div>
            @endif
        </form>
    </div>
</x-card>