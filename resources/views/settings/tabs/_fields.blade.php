@php
    $fields = $schema[$group] ?? [];
    $disabled = ! $canManage ? 'disabled' : '';
@endphp

@foreach ($fields as $field)
    @php
        $key = $field['key'];
        $value = $values[$group][$key] ?? $field['default'];
        // مفاتيح الترجمة مسطحة بنقطة ('s01.org_locale')، والمترجم يقرأ النقطة كتداخل؛ فتُقرأ المصفوفة مباشرة.
        $label = \App\Services\SettingService::fieldLabel($group, $key);
        $labelKey = match ($key) {
            'org_locale' => 'locales',
            'week_start' => 'weeks',
            'currency' => 'currencies',
            'assignment_model' => 'models',
            'cohort_basis' => 'cohorts',
            'report_default_range' => 'ranges',
            'report_timezone' => 'report_tz',
            default => null,
        };
    @endphp

    @if ($field['type'] === 'toggle')
        <label class="flex items-center justify-between gap-3 rounded-xl border border-[#E3DFD6] px-3 py-2.5 cursor-pointer @if (! $canManage) opacity-70 @endif">
            <span class="text-sm text-ink">{{ $label }}</span>
            <span class="flex items-center gap-2">
                <input type="hidden" name="{{ $key }}" value="0">
                <input type="checkbox" name="{{ $key }}" value="1" @checked((bool) $value) {{ $disabled }} class="rounded border-[#E3DFD6] text-primary focus:ring-primary" />
            </span>
        </label>
    @elseif ($field['type'] === 'select')
        <div>
            <x-input-label>{{ $label }}</x-input-label>
            <select name="{{ $key }}" class="sf-input w-full bidi-ltr" {{ $disabled }}>
                @foreach ($field['options'] as $option)
                    <option value="{{ $option }}" @selected((string) $value === (string) $option)>
                        {{ $labelKey ? __('messages.settings.options.' . $labelKey . '.' . $option) : $option }}
                    </option>
                @endforeach
            </select>
        </div>
    @elseif ($field['type'] === 'json')
        <fieldset @if (! $canManage) disabled @endif>
            <x-input-label>{{ $label }}</x-input-label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 rounded-xl border border-[#E3DFD6] p-3">
                {{-- حقل json بخيارات صريحة (أيام العمل) أو أنواع المستندات --}}
                @foreach ($field['options'] ?? $docTypes as $doc)
                    <label class="flex items-center gap-2 text-sm text-ink cursor-pointer">
                        <input type="checkbox" name="{{ $key }}[]" value="{{ $doc }}"
                            @checked(is_array($value) && in_array($doc, $value, true))
                            class="rounded border-[#E3DFD6] text-primary focus:ring-primary" />
                        {{ isset($field['options']) ? __('messages.settings.options.days.' . $doc) : __('messages.settings.doc_types.' . $doc) }}
                    </label>
                @endforeach
            </div>
            <input type="hidden" name="{{ $key }}[]" value="__none__" {{ $disabled }}>
        </fieldset>
    @else
        <div>
            <x-input-label>{{ $label }}</x-input-label>
            {{-- عنصر input صريح: @if و{{ $disabled }} داخل وسم <x-text-input> كانا يمنعان تجميع المكوّن،
                 فيصل الوسم حرفياً إلى المتصفح ولا يظهر حقل. --}}
            <input id="sf-setting-{{ $key }}" name="{{ $key }}" type="{{ $field['type'] === 'number' ? 'number' : ($field['type'] === 'date' ? 'date' : 'text') }}"
                @if ($field['type'] === 'number') min="0" @endif
                class="sf-input w-full {{ $field['type'] === 'text' ? 'bidi-ltr' : '' }}"
                value="{{ $value === null ? '' : $value }}" {{ $disabled }} autocomplete="off" />
        </div>
    @endif
@endforeach