@props([
    'items' => [],
    'active' => null,
    // يُلحق التبويب النشط بمسار التنقل في الرأس (طبقة «الشاشة» أو «تبويب السجل»).
    'crumb' => true,
    'label' => null,
])

@php
$items = is_callable($items) ? (array) $items() : (array) $items;

// كل تبويب نشط فقط إن طابق مفتاحه $active أو حمل active=true صراحة.
// (كانت الصيغة السابقة تُقيّم «&& ... ??» بأولوية خاطئة فتجعل كل التبويبات نشطة.)
$isActiveItem = static fn (array $item): bool => ($active !== null && ($item['key'] ?? null) === $active)
    || (bool) ($item['active'] ?? false);

if ($crumb) {
    foreach ($items as $item) {
        if ($isActiveItem($item)) {
            \App\Support\Screen::set((string) $item['label'], $items[0]['url'] ?? null);
            break;
        }
    }
}
@endphp

<div {{ $attributes->merge(['class' => 'sf-tabs']) }} role="tablist" @if ($label) aria-label="{{ $label }}" @endif>
    @foreach ($items as $item)
        @php
            $isActive = $isActiveItem($item);
            $url = $item['url'] ?? null;
            $count = $item['count'] ?? null;
            $disabled = (bool) ($item['disabled'] ?? false);
        @endphp
        @if ($disabled)
            <span
                role="tab"
                aria-selected="false"
                aria-disabled="true"
                class="sf-tab sf-tab-disabled"
                @if (! empty($item['hint'])) title="{{ $item['hint'] }}" @endif
            >
                {{ $item['label'] }}
            </span>
        @elseif ($url)
            <a
                href="{{ $url }}"
                role="tab"
                aria-selected="{{ $isActive ? 'true' : 'false' }}"
                @if ($isActive) aria-current="page" @endif
                class="sf-tab {{ $isActive ? 'sf-tab-active' : '' }}"
            >
                @if ($item['icon'] ?? null)
                    <x-icon :name="$item['icon']" class="w-4 h-4" />
                @endif
                {{ $item['label'] }}
                @if ($count !== null)
                    <span class="sf-tab-count">{{ $count }}</span>
                @endif
            </a>
        @else
            <button type="button" role="tab" aria-selected="{{ $isActive ? 'true' : 'false' }}" class="sf-tab {{ $isActive ? 'sf-tab-active' : '' }}">
                {{ $item['label'] }}
                @if ($count !== null)
                    <span class="sf-tab-count">{{ $count }}</span>
                @endif
            </button>
        @endif
    @endforeach
</div>
