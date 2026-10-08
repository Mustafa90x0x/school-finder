{{-- مرشحات M05 (الفرع · العام · المرحلة [· الحالة]) — شرائح منسدلة بروابط GET، تعمل فعلاً. --}}
@php
    $show ??= ['branch', 'year', 'stage'];
    $extra ??= [];
    $base = array_filter([
        'tab' => $tab, 'year' => request('year'), 'branch' => request('branch'), 'stage' => request('stage'),
        'view' => request('view'), 'status' => request('status'),
    ] + $extra, fn ($v) => $v !== null && $v !== '');
    $filterUrl = fn (string $key, $value) => route('seats.index', array_filter(array_merge($base, [$key => $value]), fn ($v) => $v !== null && $v !== ''));
    $stageOptions = collect($stages)->mapWithKeys(fn ($s) => [$s => __('m05.stages.'.$s)])->all() + ['none' => __('m05.stages.none')];
@endphp
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('m05.filters_label') }}">
    @if (in_array('branch', $show, true))
        @include('leads._filter_pill', ['key' => 'branch', 'label' => __('m05.f.branch'), 'current' => $filterBranch, 'url' => $filterUrl,
            'options' => $branches->mapWithKeys(fn ($b) => [$b->id => $b->name])->all()])
    @endif
    @if (in_array('year', $show, true))
        @include('leads._filter_pill', ['key' => 'year', 'label' => __('m05.f.year'), 'current' => $filterYear, 'url' => $filterUrl, 'neutral' => true,
            'options' => $years->mapWithKeys(fn ($y) => [$y->id => $y->name])->all()])
    @endif
    @if (in_array('stage', $show, true))
        @include('leads._filter_pill', ['key' => 'stage', 'label' => __('m05.f.stage'), 'current' => $filterStage, 'url' => $filterUrl, 'options' => $stageOptions])
    @endif
    @if (in_array('status', $show, true))
        @include('leads._filter_pill', ['key' => 'status', 'label' => __('m05.f.status'), 'current' => request('status'), 'url' => $filterUrl,
            'options' => collect(['draft', 'approved', 'superseded'])->mapWithKeys(fn ($s) => [$s => __('m05.discounts.status.'.$s)])->all()])
    @endif
    @if ($hasFilters)
        <a href="{{ route('seats.index', ['tab' => $tab]) }}" class="text-xs font-semibold text-primary-700 hover:underline px-1">{{ __('messages.common.clear_filters') }}</a>
    @endif
    @isset($countText)
        <span class="ms-auto text-[13px] text-muted" role="status">{{ $countText }}</span>
    @endisset
</div>
