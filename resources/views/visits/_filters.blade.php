{{-- مرشحات M03 المنسدلة (روابط GET تعمل دون JavaScript) + «مسح المرشحات» --}}
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.visits.filters.label') }}">
    @foreach ($filterDefs as $key => [$label, $options])
        @include('leads._filter_pill', ['key' => $key, 'label' => $label, 'options' => $options, 'current' => $filters[$key] ?? null, 'url' => $filterUrl])
    @endforeach
    @if ($hasFilters)
        <a href="{{ route('visits.index', array_filter(['tab' => $tab, 'view' => $view ?? null, 'date' => request('date'), 'when' => $tab === 'list' ? $segment : null])) }}"
           class="text-xs font-semibold text-primary-700 hover:underline px-1">{{ __('messages.visits.filters.clear') }}</a>
    @endif
</div>
