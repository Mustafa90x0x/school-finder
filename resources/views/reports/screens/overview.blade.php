{{-- M08 S01 نظرة عامة (ص 45). --}}
@php
$m = $data['metrics'];
$fmt = fn ($n) => \Illuminate\Support\Number::format($n);
$tiles = [
    ['impressions', 'impressions_unit'],
    ['sessions', 'sessions_unit'],
    ['new_leads', 'new_leads_unit'],
    ['submitted', 'submitted_unit'],
    ['accepted', 'accepted_unit'],
    ['enrolled', 'enrolled_unit'],
];
$today = $data['computed_at']->translatedFormat('j F Y');
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="sf-card overflow-hidden">
            <div class="m08-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="flex-1">{{ __('m08.units_note') }}</span></div>
            @if ($hasData)
                <div class="p-5 grid grid-cols-1 sm:grid-cols-3 gap-3">
                    @foreach ($tiles as [$key, $unit])
                        <div class="m08-met">
                            <span class="text-xs text-muted">{{ __('m08.overview.'.$key) }}</span>
                            @if ($m[$key] === null)
                                <span class="font-display text-lg font-semibold text-muted">{{ __('m08.states.not_connected') }}</span>
                                <span class="text-xs text-muted">{{ __('m08.states.not_connected_hint') }}</span>
                            @else
                                <span class="font-display text-[26px] font-semibold bidi-ltr text-right">{{ $fmt($m[$key]) }}</span>
                                <span class="text-xs text-muted">{{ __('m08.overview.'.$unit) }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                @include('reports.partials.zero')
            @endif
        </section>

        <section class="sf-card overflow-hidden">
            <div class="px-5 pt-4 pb-2">
                <h2 class="font-display text-base font-semibold">{{ __('m08.overview.trend') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('m08.overview.trend_hint', ['date' => $today]) }}</p>
            </div>
            @if (collect($data['trend'])->sum('leads') > 0)
                <div class="px-5 pb-2 flex gap-4 items-end" role="img" aria-label="{{ __('m08.overview.trend') }}">
                    @foreach ($data['trend'] as $month)
                        <div class="flex flex-col items-center gap-1.5 flex-1">
                            <div class="flex items-end gap-1 h-[150px]">
                                <div class="w-4 rounded-t bg-blue-700" style="height: {{ $month['h_leads'] }}px" title="{{ __('m08.overview.legend_leads') }}: {{ $month['leads'] }}"></div>
                                <div class="w-4 rounded-t bg-primary" style="height: {{ $month['h_submitted'] }}px" title="{{ __('m08.overview.legend_submitted') }}: {{ $month['submitted'] }}"></div>
                                <div class="w-4 rounded-t bg-green-700" style="height: {{ $month['h_enrolled'] }}px" title="{{ __('m08.overview.legend_enrolled') }}: {{ $month['enrolled'] }}"></div>
                            </div>
                            <span class="text-xs text-muted">{{ $month['label'] }}</span>
                            <span class="sr-only">{{ __('m08.overview.legend_leads') }} {{ $month['leads'] }}، {{ __('m08.overview.legend_submitted') }} {{ $month['submitted'] }}، {{ __('m08.overview.legend_enrolled') }} {{ $month['enrolled'] }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="flex flex-wrap gap-4 px-5 py-3 text-xs text-muted">
                    <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-[3px] bg-blue-700"></span>{{ __('m08.overview.legend_leads') }}</span>
                    <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-[3px] bg-primary"></span>{{ __('m08.overview.legend_submitted') }}</span>
                    <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-[3px] bg-green-700"></span>{{ __('m08.overview.legend_enrolled') }}</span>
                </div>
            @else
                @include('reports.partials.zero')
            @endif
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        @include('reports.partials.aside-card', [
            'title' => __('m08.overview.basis'),
            'rows' => [
                [__('m08.overview.basis_page'), __('m08.overview.basis_page_v')],
                [__('m08.overview.basis_trend'), __('m08.overview.basis_trend_v')],
                [__('m08.overview.basis_date'), $today],
            ],
            'note' => __('m08.overview.basis_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.overview.data'),
            'rows' => [
                [__('m08.overview.data_impr'), __('m08.overview.data_impr_v')],
                [__('m08.overview.data_rest'), __('m08.overview.data_rest_v')],
                [__('m08.overview.data_updated'), __('m08.stamp.today_at', ['time' => $data['computed_at']->format('H:i')])],
            ],
            'note' => __('m08.overview.data_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.overview.download'),
            'rows' => [
                [__('m08.overview.download_scope'), __('m08.overview.download_scope_v')],
                [__('m08.overview.download_fields'), __('m08.overview.download_fields_v')],
            ],
            'note' => __('m08.overview.download_note'),
        ])
    </aside>
</div>
