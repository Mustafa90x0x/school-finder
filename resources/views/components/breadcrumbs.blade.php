@props(['items' => []])

@php
/*
 * مسار التنقل في الرأس يعكس طبقات التنقل الثلاث (ملف التسليم ص 8):
 *   لوحة المؤسسة / التقديم والقبول / ملف الطلب / المستندات
 * الصفحة تمرر الطبقتين الأوليين (والسجل إن وُجد)، وتبويب الشاشة النشط يُلحق آلياً
 * من <x-tabs> (App\Support\Screen) — فلا تُكتب تسمية التبويب مرتين.
 */
$items = array_values((array) $items);
$screen = \App\Support\Screen::current();

if ($screen !== null) {
    $lastLabel = $items === [] ? null : ($items[array_key_last($items)]['label'] ?? null);

    if ($lastLabel !== $screen['label']) {
        if ($items !== [] && empty($items[array_key_last($items)]['url']) && ! empty($screen['parent_url'])) {
            $items[array_key_last($items)]['url'] = $screen['parent_url'];
        }
        $items[] = ['label' => $screen['label']];
    }
}
@endphp

<nav {{ $attributes->merge(['class' => 'items-center min-w-0']) }} aria-label="{{ __('messages.shell.breadcrumb') }}">
    <ol class="flex items-center gap-2 text-sm min-w-0">
        @foreach ($items as $item)
            <li class="flex items-center gap-2 min-w-0 {{ $loop->last ? '' : 'hidden md:flex' }}">
                @if (! $loop->first)
                    <span class="text-muted/70 shrink-0 hidden md:inline" aria-hidden="true">/</span>
                @endif

                @if (! $loop->last && ! empty($item['url']))
                    <a href="{{ $item['url'] }}" class="text-muted hover:text-primary-700 truncate transition-colors">
                        {{ $item['label'] }}
                    </a>
                @elseif ($loop->last)
                    <span class="text-ink font-semibold truncate whitespace-nowrap" aria-current="page">
                        {{ $item['label'] }}
                    </span>
                @else
                    <span class="text-muted truncate">{{ $item['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
