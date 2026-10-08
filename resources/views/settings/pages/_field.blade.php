{{-- حقل إعداد واحد داخل حوار التعديل؛ النوع من SettingsPageService::field(). --}}
@php
    $def = $pages->field($key);
    $label = $pages->label($key);
    $current = old($key, $values[$key]['value'] ?? ($def['default'] ?? null));
    $fid = 'm11-f-'.$key;
    $optionLabel = function ($option) use ($key, $def) {
        if ($key === 'date_format') return \App\Services\SettingsPageService::dateFormatLabel($option);
        if ($key === 'org_locale') return __('m11.locale_names.'.$option);
        if ($key === 'report_timezone') return __('m11.report_tz.'.$option);
        if ($key === 'org_timezone') return \Illuminate\Support\Facades\Lang::has('m11.tz_names.'.$option) ? __('m11.tz_names.'.$option) : (string) $option;
        $sets = [ 'week_start' => 'weeks', 'currency' => 'currencies', 'assignment_model' => 'models', 'cohort_basis' => 'cohorts', 'report_default_range' => 'ranges', 'report_timezone' => 'report_tz', 'work_days' => 'days'];
        if (isset($sets[$key])) {
            return __('messages.settings.options.'.$sets[$key].'.'.$option);
        }
        return match ($key) {
            'docs_required', 'docs_optional' => __('messages.settings.doc_types.'.$option),
            'assessment_stages' => __('messages.campaigns.stages.'.$option),
            'enrollment_requirements' => __('m11.options.enrollment_requirements.'.$option),
            default => (string) $option,
        };
    };
@endphp
<div>
    @switch($def['type'])
        @case('toggle')
            <label class="flex items-center justify-between gap-3 rounded-xl border border-line px-3 py-2.5 cursor-pointer">
                <span class="text-sm text-ink">{{ $label }}</span>
                <input type="hidden" name="{{ $key }}" value="0">
                <input type="checkbox" name="{{ $key }}" value="1" @checked((bool) $current) class="rounded border-line text-primary-600">
            </label>
            @break
        @case('select')
            <label class="sf-label" for="{{ $fid }}">{{ $label }}</label>
            <select id="{{ $fid }}" name="{{ $key }}" class="sf-input">
                @foreach (($key === 'date_format' && $current && ! in_array($current, $def['options'], true) ? [$current, ...$def['options']] : $def['options']) as $option)
                    <option value="{{ $option }}" @selected((string) $current === (string) $option)>{{ $optionLabel($option) }}</option>
                @endforeach
            </select>
            @break
        @case('json')
            <fieldset>
                <legend class="sf-label">{{ $label }}</legend>
                <input type="hidden" name="{{ $key }}[]" value="__none__">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 rounded-xl border border-line p-3">
                    @foreach ($def['options'] as $option)
                        <label class="flex items-center gap-2 text-sm cursor-pointer">
                            <input type="checkbox" name="{{ $key }}[]" value="{{ $option }}" @checked(in_array($option, (array) $current, true)) class="rounded border-line text-primary-600">
                            {{ $optionLabel($option) }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @break
        @case('list')
            <label class="sf-label" for="{{ $fid }}">{{ $label }}</label>
            <textarea id="{{ $fid }}" name="{{ $key }}" rows="4" class="sf-input">{{ is_array($current) ? implode("\n", $current) : $current }}</textarea>
            @break
        @case('periods')
            <fieldset>
                <legend class="sf-label">{{ $label }}</legend>
                <div class="space-y-2">
                    @forelse ($branches as $branch)
                        @php $p = ((array) $current)[(string) $branch->id] ?? ((array) $current)[$branch->id] ?? []; @endphp
                        <div class="grid grid-cols-1 sm:grid-cols-[1fr_9rem_9rem] gap-2 items-center">
                            <span class="text-sm">{{ $branch->name }}</span>
                            <input type="date" name="{{ $key }}[{{ $branch->id }}][from]" value="{{ $p['from'] ?? '' }}" class="sf-input bidi-ltr" aria-label="{{ $branch->name }} — from">
                            <input type="date" name="{{ $key }}[{{ $branch->id }}][to]" value="{{ $p['to'] ?? '' }}" class="sf-input bidi-ltr" aria-label="{{ $branch->name }} — to">
                        </div>
                    @empty
                        <p class="text-xs text-muted">{{ __('m11.empty.structure.0') }}</p>
                    @endforelse
                </div>
            </fieldset>
            @break
        @default
            <label class="sf-label" for="{{ $fid }}">{{ $label }}</label>
            <input id="{{ $fid }}" name="{{ $key }}" type="{{ $def['type'] === 'number' ? 'number' : 'text' }}"
                @if ($def['type'] === 'number') min="{{ $def['min'] ?? 0 }}" max="{{ $def['max'] ?? 100000 }}" @endif
                value="{{ is_array($current) ? '' : $current }}" class="sf-input {{ $def['type'] === 'text' && $key !== 'operating_name' ? 'bidi-ltr' : '' }}" autocomplete="off">
    @endswitch
    @error($key)
        <p class="sf-error-text">{{ $message }}</p>
    @enderror
</div>
