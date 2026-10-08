{{--
    مرشّح على شكل حبة بسهم (تصميم M09 S01/S04: «الفرع ⌄»). يعيد استعمال نمط اللوحة sf-filter-pill
    (كمرشحات M02)، والخيارات روابط GET عادية تعمل بلا JavaScript وتعيد القائمة إلى الصفحة الأولى.

    $key · $label · $options [value => label] · $current · $url(key, value)
    :fixed="true" — مرشح له قيمة دائمًا (مثل الفترة): يعرض «التسمية: القيمة» ولا خيار «الكل».
--}}
@props(['key', 'label', 'options' => [], 'current' => null, 'url', 'fixed' => false])
@php
    $isSet = $current !== null && $current !== '' && array_key_exists((string) $current, $options);
    $menuId = 'm09-filter-'.$key;
@endphp
<div class="relative" x-data="{ open: false }" @keydown.escape="open = false" @click.outside="open = false">
    <button type="button"
            @class(['sf-filter-pill', 'is-set' => $isSet && ! $fixed])
            :aria-expanded="open.toString()" aria-haspopup="true" aria-controls="{{ $menuId }}"
            @click="open = !open">
        @if ($isSet)
            <span @class(['text-muted' => ! $fixed])>{{ $label }}:</span>
            <span @class(['font-semibold' => ! $fixed, 'max-w-[12rem] truncate'])>{{ $options[(string) $current] }}</span>
        @else
            <span>{{ $label }}</span>
        @endif
        <x-icon name="chevron-down" class="w-3.5 h-3.5 text-muted" />
    </button>
    <div id="{{ $menuId }}" x-cloak x-show="open" x-transition.opacity
         class="absolute z-30 mt-1 min-w-[12rem] max-h-72 overflow-y-auto sf-card shadow-pop p-1.5 start-0">
        @unless ($fixed)
            <a href="{{ $url($key, null) }}" class="sf-menu-item {{ $isSet ? '' : 'is-on' }}" @if (! $isSet) aria-current="true" @endif>
                {{ __('m09m10.members.chips.all') }}
            </a>
        @endunless
        @foreach ($options as $value => $optionLabel)
            @php $on = $isSet && (string) $current === (string) $value; @endphp
            <a href="{{ $url($key, $value) }}" class="sf-menu-item {{ $on ? 'is-on' : '' }}" @if ($on) aria-current="true" @endif>
                {{ $optionLabel }}
            </a>
        @endforeach
    </div>
</div>
