{{--
    مرشح على شكل شريحة منسدلة (تصميم M02 S01): «التسمية: القيمة الحالية».
    الخيارات روابط GET عادية — تعمل دون JavaScript، وتُعيد القائمة إلى الصفحة الأولى.
    $key · $label · $options [value => label] · $current · $url(key, value)
--}}
@php
    $currentLabel = ($current !== null && $current !== '' && array_key_exists((string) $current, $options))
        ? $options[(string) $current]
        : __('messages.leads.list.all');
    $isSet = $current !== null && $current !== '';
    $menuId = 'sf-filter-' . $key;
@endphp
<div class="relative" x-data="{ open: false }" @keydown.escape="open = false" @click.outside="open = false">
    <button type="button"
            class="sf-filter-pill {{ $isSet && empty($neutral) ? 'is-set' : '' }}"
            :aria-expanded="open.toString()" aria-haspopup="true" aria-controls="{{ $menuId }}"
            @click="open = !open">
        <span class="text-muted">{{ $label }}:</span>
        <span class="font-semibold">{{ $currentLabel }}</span>
        <x-icon name="chevron-down" class="w-3.5 h-3.5 text-muted" />
    </button>
    <div id="{{ $menuId }}" x-cloak x-show="open" x-transition.opacity
         class="absolute z-30 mt-1 min-w-[12rem] max-h-72 overflow-y-auto sf-card shadow-pop p-1.5 start-0">
        @if (empty($neutral))
            <a href="{{ $url($key, null) }}" class="sf-menu-item {{ $isSet ? '' : 'is-on' }}" @if (! $isSet) aria-current="true" @endif>
                {{ __('messages.leads.list.all') }}
            </a>
        @endif
        @foreach ($options as $value => $optionLabel)
            @php $on = $isSet && (string) $current === (string) $value; @endphp
            <a href="{{ $url($key, $value) }}" class="sf-menu-item {{ $on ? 'is-on' : '' }}" @if ($on) aria-current="true" @endif>
                {{ $optionLabel }}
            </a>
        @endforeach
    </div>
</div>
