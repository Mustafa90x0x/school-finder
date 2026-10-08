{{--
    شرائح المرشحات + عدّ العرض (لوحة التصميم ص 6، 20–23). روابط GET حقيقية تعيد إلى الصفحة الأولى.
    $keys: قائمة المفاتيح · $filterOptions · $filters · $countText · $filterUrl · $clearUrl · $hasFilters
--}}
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.applications.list.filters_label') }}">
    @foreach ($keys as $key => $label)
        @include('leads._filter_pill', [
            'key' => $key,
            'label' => $label,
            'options' => $filterOptions[$key] ?? [],
            'current' => $filters[$key] ?? null,
            'url' => $filterUrl,
        ])
    @endforeach
    @if ($hasFilters)
        <a href="{{ $clearUrl }}" class="text-xs font-semibold text-primary-700 hover:underline px-1">{{ __('m04.list.clear') }}</a>
    @endif
    <span class="ms-auto text-sm text-muted" role="status">{{ $countText }}</span>
</div>
