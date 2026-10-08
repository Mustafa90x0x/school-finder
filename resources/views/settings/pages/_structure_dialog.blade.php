{{-- حوار تعديل/إضافة فرع أو عام دراسي. --}}
@php
    $isYear = $kind === 'year';
    $action = $isYear
        ? ($model ? route('settings.structure.years.update', $model) : route('settings.structure.years.store'))
        : ($model ? route('settings.structure.branches.update', $model) : route('settings.structure.branches.store'));
    $labels = __('m11.structure.'.($isYear ? 'year_fields' : 'branch_fields'));
    $uid = $kind.'-'.($model?->id ?? 'new');
@endphp
<dialog x-ref="dlg" class="m11-dialog text-right" aria-labelledby="m11-sd-{{ $uid }}">
    <form method="POST" action="{{ $action }}" class="space-y-3">
        @csrf
        @if ($model) @method('PATCH') @endif
        <h2 id="m11-sd-{{ $uid }}" class="font-display font-semibold text-base">{{ $model ? __('m11.structure.edit_'.$kind) : __('m11.structure.add_'.$kind) }}</h2>
        @if ($isYear)
            @foreach (['name', 'code'] as $f)
                <div><label class="sf-label" for="sd-{{ $uid }}-{{ $f }}">{{ $labels[$f] }}</label>
                <input id="sd-{{ $uid }}-{{ $f }}" name="{{ $f }}" class="sf-input" required maxlength="{{ $f === 'name' ? 60 : 20 }}" value="{{ $model?->{$f} }}"></div>
            @endforeach
            <div class="grid grid-cols-2 gap-3">
                @foreach (['starts_at', 'ends_at'] as $f)
                    <div><label class="sf-label" for="sd-{{ $uid }}-{{ $f }}">{{ $labels[$f] }}</label>
                    <input id="sd-{{ $uid }}-{{ $f }}" type="date" name="{{ $f }}" class="sf-input bidi-ltr" required value="{{ $model?->{$f}?->format('Y-m-d') }}"></div>
                @endforeach
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_current" value="0"><input type="checkbox" name="is_current" value="1" @checked($model?->is_current) class="rounded border-line">{{ $labels['is_current'] }}</label>
        @else
            @foreach (['name' => 120, 'code' => 20, 'phone' => 30, 'email' => 120, 'address' => 255] as $f => $max)
                <div><label class="sf-label" for="sd-{{ $uid }}-{{ $f }}">{{ $labels[$f] }}</label>
                <input id="sd-{{ $uid }}-{{ $f }}" name="{{ $f }}" class="sf-input {{ in_array($f, ['code', 'phone', 'email'], true) ? 'bidi-ltr' : '' }}" maxlength="{{ $max }}" @if (in_array($f, ['name', 'code'], true)) required @endif value="{{ $model?->{$f} }}"></div>
            @endforeach
            @if ($model)
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($model->is_active) class="rounded border-line">{{ $labels['is_active'] }}</label>
            @endif
        @endif
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" class="sf-btn sf-btn-secondary" @click="$refs.dlg.close()">{{ __('m11.cancel') }}</button>
            <button type="submit" class="sf-btn sf-btn-primary">{{ __('m11.save') }}</button>
        </div>
    </form>
</dialog>
