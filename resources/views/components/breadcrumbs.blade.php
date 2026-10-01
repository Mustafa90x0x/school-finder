@props(['items' => []])

<nav {{ $attributes->merge(['class' => 'items-center gap-1 min-w-0']) }} aria-label="Breadcrumb">
    <ol class="flex items-center gap-1 text-xs">
        @foreach ($items as $index => $item)
            @php
                $isLast = $loop->last;
            @endphp
            <li class="flex items-center gap-1 min-w-0">
                @if (! $loop->first)
                    <x-icon name="chevron-left" class="w-3.5 h-3.5 text-muted shrink-0" />
                @endif

                @if (! $isLast && ! empty($item['url']))
                    <a href="{{ $item['url'] }}" class="text-muted hover:text-primary-700 truncate transition-colors">
                        {{ $item['label'] }}
                    </a>
                @else
                    <span class="text-ink font-medium truncate whitespace-nowrap" aria-current="page">
                        {{ $item['label'] }}
                    </span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>