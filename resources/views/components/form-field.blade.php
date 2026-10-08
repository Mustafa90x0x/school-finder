{{--
    حقل نموذج: تسمية · عنصر إدخال · تلميح · مطلوب · خطأ تحقق · تعطيل.

        <x-form-field name="first_name" :label="__('…')" required />
        <x-form-field name="grade" type="select" :options="['KG1' => 'KG1']" :placeholder="__('messages.common.all')" />
        <x-form-field name="notes" type="textarea" :hint="__('…')" />
        <x-form-field name="year" :label="__('…')" :disabled="true" :hint="__('مطلوب قبل أول حفظ')" />
        // عنصر مخصص: يُمرَّر في الخانة ويأخذ المعرّف من $id
        <x-form-field name="when" :label="__('…')" id="when-input"> <input id="when-input" … /> </x-form-field>

    الخطأ يُقرأ من حقيبة $bag (افتراضياً default) بالمفتاح المنقوط (branches[3] ← branches.3)،
    ويُربط بالعنصر عبر aria-invalid و aria-describedby.
--}}
@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'required' => false,
    'disabled' => false,
    'options' => [],
    'placeholder' => null,
    'id' => null,
    'bag' => 'default',
])

@php
    $id ??= 'f-'.\Illuminate\Support\Str::slug(str_replace(['[', ']'], ['-', ''], $name)).'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(4));
    $errorKey = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $error = isset($errors) ? $errors->getBag($bag)->first($errorKey) : null;
    $hintId = $hint ? $id.'-hint' : null;
    $errorId = $error ? $id.'-error' : null;
    $describedBy = trim(implode(' ', array_filter([$hintId, $errorId])));
    $current = old($errorKey, $value);
    $control = trim((string) $slot) !== '';
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'space-y-1']) }}>
    @if ($label)
        <label for="{{ $id }}" class="sf-label">
            {{ $label }}
            @if ($required)
                <span class="text-red-500" aria-hidden="true">*</span>
                <span class="sr-only">({{ __('messages.common.required') }})</span>
            @endif
        </label>
    @endif

    @if ($control)
        {{ $slot }}
    @elseif ($type === 'select')
        <select
            id="{{ $id }}" name="{{ $name }}"
            @class(['sf-input', 'border-red-500' => $error])
            @required($required) @disabled($disabled)
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('class') }}
        >
            @if ($placeholder !== null)
                <option value="">{{ $placeholder }}</option>
            @endif
            @foreach ($options as $optValue => $optLabel)
                <option value="{{ $optValue }}" @selected((string) $current === (string) $optValue)>{{ $optLabel }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea
            id="{{ $id }}" name="{{ $name }}" rows="3"
            @class(['sf-input', 'border-red-500' => $error])
            @required($required) @disabled($disabled)
            @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('class') }}
        >{{ $current }}</textarea>
    @else
        <input
            id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
            value="{{ $type === 'password' ? '' : $current }}"
            @class(['sf-input', 'border-red-500' => $error])
            @required($required) @disabled($disabled)
            @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('class') }}
        />
    @endif

    @if ($hint)
        <p id="{{ $hintId }}" class="sf-hint">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $errorId }}" class="sf-error-text">{{ $error }}</p>
    @endif
</div>
