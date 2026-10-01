@props([
    'items' => [],
    'active' => null,
])

@php
$items = is_callable($items) ? (array) $items() : (array) $items;
@endphp

<div {{ $attributes->merge(['class' => 'sf-tabs']) }} role="tablist">
    @foreach ($items as $item)
        @php
            $isActive = ($active !== null && $item['key'] ?? null === $active) || ($item['active'] ?? false);
            $url = $item['url'] ?? null;
        @endphp
        @if ($url)
            <a
                href="{{ $url }}"
                role="tab"
                aria-selected="{{ $isActive ? 'true' : 'false' }}"
                class="sf-tab {{ $isActive ? 'sf-tab-active' : '' }}"
            >
                @if ($item['icon'] ?? null)
                    <x-icon :name="$item['icon']" class="w-4 h-4" />
                @endif
                {{ $item['label'] }}
                @if ($item['count'] ?? null !== null)
                    <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded-full {{ $isActive ? 'bg-primary-100 text-primary-700' : 'bg-gray-100 text-muted' }}">{{ $item['count'] }}</span>
                @endif
            </a>
        @else
            <button type="button" role="tab" aria-selected="{{ $isActive ? 'true' : 'false' }}" class="sf-tab {{ $isActive ? 'sf-tab-active' : '' }}">
                {{ $item['label'] }}
            </button>
        @endif
    @endforeach
</div>