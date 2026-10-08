{{-- M08 S03 المصادر والحملات (ص 47). نموذج الإسناد ونافذته وإصدار التعريف [ ] قرارات معلقة تُعرض كما هي. --}}
@php
$fmt = fn ($n) => \Illuminate\Support\Number::format($n);
$cols = 'grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_70px_100px_80px_minmax(0,1.1fr)_90px]';
$attr = config('schoolfinder.attribution');
$codified = (bool) ($attr['model_codified'] ?? false);
$q = $data['quality'];
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="sf-card overflow-hidden" role="table" aria-label="{{ __('m08.sources.title') }}">
            <div class="px-5 pt-4 pb-3">
                <h2 class="font-display text-base font-semibold">{{ __('m08.sources.title') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('m08.sources.hint') }}</p>
            </div>
            <div class="m08-info border-t border-[#EEEBE4]"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="flex-1">{{ __('m08.sources.note') }}</span></div>
            @if ($hasData)
                <div class="overflow-x-auto">
                    <div class="min-w-[48rem]">
                        <div role="row" class="grid {{ $cols }} gap-3 px-4 py-2.5 border-b border-line bg-[#FAF8F4] text-xs font-semibold text-muted">
                            @foreach (__('m08.sources.cols') as $label)<div role="columnheader">{{ $label }}</div>@endforeach
                        </div>
                        @foreach ($data['rows'] as $row)
                            <div role="row" class="grid {{ $cols }} gap-3 items-center px-4 py-3 border-b border-[#EEEBE4] text-[13px]">
                                <div role="cell"><span class="font-semibold">{{ $row['label'] }}</span><div class="text-xs text-muted">{{ __('m08.sources.visits_done', ['n' => $row['visits_done']]) }}</div></div>
                                <div role="cell">{{ $row['funded'] ? ($row['attributed'] < $row['leads'] ? __('m08.sources.funded_part', ['n' => $row['attributed']]) : __('m08.sources.funded')) : __('m08.sources.unfunded') }}</div>
                                <div role="cell" class="font-display font-semibold">{{ $fmt($row['leads']) }}</div>
                                <div role="cell">{{ $fmt($row['submitted']) }}</div>
                                <div role="cell">{{ $fmt($row['enrolled']) }}</div>
                                <div role="cell">@if ($row['funded'])<span>{{ __('m08.sources.cost_pending') }}</span>@else<span class="text-muted">—</span>@endif</div>
                                <div role="cell">{{ $row['conversion'] === null ? '—' : $row['conversion'].'٪' }}</div>
                            </div>
                        @endforeach
                        <div role="row" class="grid {{ $cols }} gap-3 items-center px-4 py-3 text-[13px] font-semibold bg-[#FAF8F4]">
                            <div role="cell">{{ __('m08.sources.total') }}</div>
                            <div role="cell"></div>
                            <div role="cell">{{ $fmt($data['totals']['leads']) }}</div>
                            <div role="cell">{{ $fmt($data['totals']['submitted']) }}</div>
                            <div role="cell">{{ $fmt($data['totals']['enrolled']) }}</div>
                            <div role="cell"></div>
                            <div role="cell">{{ $data['totals']['conversion'] === null ? '—' : $data['totals']['conversion'].'٪' }}</div>
                        </div>
                    </div>
                </div>
            @else
                @include('reports.partials.zero')
            @endif
        </section>

        {{-- «المصادر والحملات»: الحملات المعروضة وما نُسب إليها (العرض فقط في سياق الإسناد). --}}
        <section class="sf-card overflow-hidden" aria-label="{{ __('m08.sources.campaigns') }}">
            <div class="px-5 pt-4 pb-3 flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="font-display text-base font-semibold">{{ __('m08.sources.campaigns') }}</h2>
                    <p class="mt-1 text-xs text-muted">{{ __('m08.sources.campaigns_hint') }}</p>
                </div>
                @if ($can('M07'))
                    <a href="{{ route('campaigns.index') }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('messages.module.M07') }}</a>
                @endif
            </div>
            @if ($data['campaigns'] === [])
                <p class="px-5 pb-5 text-sm text-muted">{{ __('m08.sources.no_campaigns') }}</p>
            @else
                @php $ccols = 'grid-cols-[minmax(8rem,1.5fr)_minmax(4.5rem,97px)_minmax(3rem,86px)_minmax(4.5rem,88px)_minmax(4rem,88px)_minmax(7rem,124px)_minmax(4.5rem,97px)]'; @endphp
                <div class="overflow-x-auto" role="table" aria-label="{{ __('m08.sources.campaigns') }}">
                    <div class="min-w-[44rem]">
                        <div role="row" class="grid {{ $ccols }} gap-2 px-4 py-2.5 border-y border-line bg-[#FAF8F4] text-xs font-semibold text-muted">
                            @foreach (__('m08.sources.campaign_cols') as $label)<div role="columnheader">{{ $label }}</div>@endforeach
                        </div>
                        @foreach ($data['campaigns'] as $c)
                            <div role="row" class="grid {{ $ccols }} gap-2 items-center px-4 py-3 border-b border-[#EEEBE4] text-[13px]">
                                <div role="cell" class="font-medium">
                                    @if ($can('M07'))<a href="{{ route('campaigns.show', $c['id']) }}" class="text-ink hover:underline">{{ $c['name'] }}</a>@else{{ $c['name'] }}@endif
                                    <div class="text-xs text-muted">{{ $c['status_label'] }}</div>
                                </div>
                                <div role="cell">@if ($c['package_label'])<span class="sf-badge badge-gray bidi-ltr">{{ $c['package_label'] }}</span>@else<span class="text-muted">{{ __('m08.sources.no_package') }}</span>@endif</div>
                                <div role="cell" class="font-display font-semibold">{{ $fmt($c['leads']) }}</div>
                                <div role="cell" class="font-display">{{ $fmt($c['submitted']) }}</div>
                                <div role="cell" class="font-display">{{ $fmt($c['enrolled']) }}</div>
                                <div role="cell">@if ($c['leads'] > 0){{ __('m08.sources.cost_pending') }}@else<span class="text-muted">—</span>@endif</div>
                                <div role="cell">{{ $c['conversion'] === null ? '—' : $c['conversion'].'٪' }}</div>
                            </div>
                        @endforeach
                        <div role="row" class="grid {{ $ccols }} gap-2 items-center px-4 py-3 text-[13px]">
                            <div role="cell" class="text-muted">{{ config('schoolfinder.attribution.unattributed_label') }}</div>
                            <div role="cell"></div>
                            <div role="cell" class="font-display font-semibold">{{ $fmt($data['unattributed']) }}</div>
                            <div role="cell" class="col-span-4 text-xs text-muted">{{ __('messages.reports.unattributed_note') }}</div>
                        </div>
                    </div>
                </div>
            @endif
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        @include('reports.partials.aside-card', [
            'title' => __('m08.sources.attribution'),
            'rows' => [
                [__('m08.sources.model'), $codified ? __('messages.reports.attribution.model_manual') : __('m08.sources.model_pending'), null, ''],
                [__('m08.sources.window'), $codified && ! empty($attr['window_days']) ? __('messages.reports.attribution.window_days', ['days' => $attr['window_days']]) : __('m08.sources.window_pending'), null, ''],
                [__('m08.sources.version'), ! empty($attr['definition_version']) ? $attr['definition_version'] : __('m08.sources.version_pending'), null, ''],
                [__('m08.sources.unattributed'), __('m08.sources.unattributed_v', ['n' => $fmt($data['unattributed']), 'total' => $fmt($data['totals']['leads'])])],
            ],
            'note' => __('m08.sources.attribution_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.sources.quality'),
            'rows' => array_values(array_filter([
                [__('m08.sources.best'), $q['best_conversion'] ? $q['best_conversion']['label'].' · '.$q['best_conversion']['conversion'].'٪' : '—'],
                [__('m08.sources.biggest'), $q['biggest'] ? __('m08.sources.biggest_v', ['label' => $q['biggest']['label'], 'n' => $q['biggest']['leads']]) : '—'],
                $q['any_funded'] ? [__('m08.sources.costliest'), __('m08.sources.costliest_v')] : null,
            ])),
            'note' => __('m08.sources.quality_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.sources.limits'),
            'note' => __('m08.sources.limits_note'),
        ])
    </aside>
</div>
