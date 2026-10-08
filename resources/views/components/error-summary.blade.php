{{--
    ملخص أخطاء التحقق — يعرض رسائل حقيبة أخطاء واحدة بصيغة موحّدة.

        <x-error-summary />                                   // الحقيبة الافتراضية
        <x-error-summary bag="filters" :title="__('messages.filters.summary_title')"
                         :hint="__('messages.filters.summary_hint')" />
        <x-error-summary :only="['branches', 'role_id']" />   // حقول بعينها

    role="alert" يعلن الخطأ لقارئ الشاشة فور العرض، ولا يُرسم شيء حين لا توجد أخطاء.
--}}
@props([
    'bag' => 'default',
    'title' => null,
    'hint' => null,
    'only' => null,
])

@php
    $bagErrors = isset($errors) ? $errors->getBag($bag) : new \Illuminate\Support\MessageBag;
    $messages = $only
        ? collect((array) $only)->flatMap(fn ($key) => $bagErrors->get($key))->all()
        : $bagErrors->all();
    $messages = array_values(array_unique($messages));
    $titleId = 'sf-errors-'.$bag.'-title';
@endphp

@if ($messages !== [])
    <div
        {{ $attributes->merge(['class' => 'rounded-lg border border-red-500/30 bg-red-100/60 px-4 py-3 text-sm text-red-700']) }}
        role="alert"
        aria-labelledby="{{ $titleId }}"
        tabindex="-1"
    >
        <p id="{{ $titleId }}" class="font-semibold">{{ $title ?? __('messages.ui.errors_title') }}</p>
        @if ($hint)
            <p class="mt-1 text-xs">{{ $hint }}</p>
        @endif
        <ul class="mt-2 list-disc ps-5 space-y-1 text-xs">
            @foreach ($messages as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
