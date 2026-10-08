{{--
    شريط مرشحات عام (GET) — بحث نصي · قوائم اختيار · تطبيق · إعادة ضبط · عرض أخطاء التحقق.

        <x-filter-bar
            :search="request('search')"
            :search-placeholder="__('messages.shell.search_placeholder')"
            :filters="[
                ['name' => 'status', 'label' => __('messages.common.status'), 'options' => $statusOptions, 'value' => request('status')],
                ['name' => 'branch', 'label' => __('…'), 'options' => $branchOptions, 'value' => request('branch')],
            ]"
            :preserve="['tab']"
            :reset-url="route('leads.index', ['tab' => $tab])" />

    options: [القيمة => التسمية] يمرّرها المتحكم من المفردات القائمة — لا قيم مكتوبة هنا.
    الخادم يتحقق من كل قيمة (App\Http\Requests\Filters)؛ الأخطاء تُعرض من حقيبة "filters".
    preserve: معاملات الاستعلام الحالية التي تُحمل مع النموذج (كالتبويب) دون أن تكون مرشحات.
--}}
@props([
    'action' => null,
    'search' => null,
    'searchName' => 'search',
    'searchPlaceholder' => null,
    'withSearch' => true,
    'filters' => [],
    'preserve' => [],
    'resetUrl' => null,
    'bag' => 'filters',
    'errorTitle' => null,
    'errorHint' => null,
])

@php
    $formId = 'sf-filters-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
    $bagErrors = isset($errors) ? $errors->getBag($bag) : new \Illuminate\Support\MessageBag;
    $preserved = collect((array) $preserve)
        ->mapWithKeys(fn ($key) => [$key => request()->query($key)])
        ->filter(fn ($v) => is_scalar($v) && $v !== '');
@endphp

<div {{ $attributes->merge(['class' => 'space-y-3']) }}>
    <x-error-summary
        :bag="$bag"
        :title="$errorTitle ?? __('messages.filters.summary_title')"
        :hint="$errorHint ?? __('messages.filters.summary_hint')"
    />

    <form id="{{ $formId }}" method="GET" action="{{ $action ?? url()->current() }}" role="search" aria-label="{{ __('messages.ui.filters_label') }}"
          class="flex flex-wrap items-end gap-3">
        @foreach ($preserved as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach

        @if ($withSearch)
            <div class="min-w-[12rem] flex-1">
                <label for="{{ $formId }}-search" class="sr-only">{{ __('messages.common.search') }}</label>
                <input id="{{ $formId }}-search" type="search" name="{{ $searchName }}" value="{{ $search }}"
                       placeholder="{{ $searchPlaceholder ?? __('messages.common.search_placeholder') }}"
                       @class(['sf-input', 'border-red-500' => $bagErrors->has($searchName)])
                       @if ($bagErrors->has($searchName)) aria-invalid="true" @endif>
            </div>
        @endif

        @foreach ($filters as $filter)
            @php
                $fname = $filter['name'];
                $fid = $formId.'-'.$fname;
                $invalid = $bagErrors->has($fname);
            @endphp
            <div class="min-w-[9rem]">
                <label for="{{ $fid }}" class="sf-label">{{ $filter['label'] ?? $fname }}</label>
                <select id="{{ $fid }}" name="{{ $fname }}" @class(['sf-input', 'border-red-500' => $invalid])
                        @if ($invalid) aria-invalid="true" aria-describedby="{{ $fid }}-error" @endif>
                    <option value="">{{ $filter['placeholder'] ?? __('messages.ui.select_all') }}</option>
                    @foreach ($filter['options'] ?? [] as $optValue => $optLabel)
                        <option value="{{ $optValue }}" @selected((string) ($filter['value'] ?? '') === (string) $optValue)>{{ $optLabel }}</option>
                    @endforeach
                </select>
                @if ($invalid)
                    <p id="{{ $fid }}-error" class="sf-error-text">{{ $bagErrors->first($fname) }}</p>
                @endif
            </div>
        @endforeach

        {{ $slot }}

        <div class="flex items-center gap-2">
            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.ui.apply_filters') }}</button>
            @if ($resetUrl)
                <a href="{{ $resetUrl }}" class="sf-btn sf-btn-ghost sf-btn-sm">{{ __('messages.ui.reset_filters') }}</a>
            @endif
        </div>
    </form>
</div>
