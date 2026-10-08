{{-- حوار تعديل جزئي لحقول إعداد (PATCH settings.pages.update). يُضمَّن داخل عنصر x-data. --}}
<dialog x-ref="dlg" class="m11-dialog" aria-labelledby="m11-dlg-{{ $page }}-{{ $dlgRow }}">
    <form method="POST" action="{{ route('settings.pages.update', $page) }}" class="space-y-4">
        @csrf
        @method('PATCH')
        <input type="hidden" name="loaded_at" value="{{ $loadedAt }}">
        <input type="hidden" name="row" value="{{ $dlgRow }}">
        <h2 id="m11-dlg-{{ $page }}-{{ $dlgRow }}" class="font-display font-semibold text-base">{{ $dlgTitle }}</h2>
        @foreach ($dlgFields as $key)
            @include('settings.pages._field', ['key' => $key])
            @if (in_array($key, $dlgUnenforced ?? [], true))
                <p class="text-[11px] text-muted -mt-2">{{ __('m11.field_not_enforced') }}</p>
            @endif
        @endforeach
        @if (collect($dlgFields)->contains(fn ($k) => ($pages->field($k)['type'] ?? null) === 'number' && ! ($values[$k]['adopted'] ?? false)))
            <p class="text-[11px] text-muted">{{ __('messages.settings.number_rule_hint') }}</p>
        @endif
        @if (! empty($dlgNote))
            <p class="text-[11px] text-muted">{{ $dlgNote }}</p>
        @endif
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" class="sf-btn sf-btn-secondary" @click="$refs.dlg.close()">{{ __('m11.cancel') }}</button>
            <button type="submit" class="sf-btn sf-btn-primary">{{ __('m11.save') }}</button>
        </div>
    </form>
</dialog>
