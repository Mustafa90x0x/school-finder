@props([
    'color' => 'gray',
    'dot' => false,
])

@php
if (! in_array($color, ['teal', 'green', 'amber', 'red', 'blue', 'gray'], true)) {
    $color = 'gray';
}
@endphp

<span {{ $attributes->merge(['class' => 'sf-badge badge-' . $color]) }}>
    @if ($dot)
        <span class="sf-dot" aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>