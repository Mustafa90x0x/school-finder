{{-- M08 S02 مسار التحويل (ص 46). وحدة الفوج: فرص أُنشئت في الفترة، ونتائجها حتى اليوم. --}}
@use('App\Services\Reports\ReportInsightService', 'RI')
@php
$fmt = fn ($n) => \Illuminate\Support\Number::format($n);
$cols = 'grid-cols-[minmax(0,1.6fr)_90px_120px_minmax(0,1fr)]';
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="sf-card overflow-hidden" role="table" aria-label="{{ __('m08.tabs.funnel') }}">
            <div class="m08-info"><x-icon name="info" class="w-4 h-4 shrink-0" />
                <span class="flex-1">{{ __('m08.funnel.note', ['started' => $data['direct']['started'], 'without' => $data['direct']['without_visit']]) }}</span>
            </div>
            @if ($hasData)
                <div class="overflow-x-auto">
                    <div class="min-w-[40rem]">
                        <div role="row" class="grid {{ $cols }} gap-3 px-4 py-2.5 border-b border-line bg-[#FAF8F4] text-xs font-semibold text-muted">
                            @foreach (__('m08.funnel.cols') as $label)<div role="columnheader">{{ $label }}</div>@endforeach
                        </div>
                        @foreach ($data['steps'] as $step)
                            @php [$title, $sub] = __('m08.funnel.steps.'.$step['key']); @endphp
                            <div role="row" class="grid {{ $cols }} gap-3 items-center px-4 py-3 border-b border-[#EEEBE4] last:border-b-0 text-[13px]">
                                <div role="cell"><span class="font-semibold">{{ $title }}</span><div class="text-xs text-muted">{{ $sub }}</div></div>
                                <div role="cell" class="font-display font-semibold">
                                    @if ($step['count'] === null)
                                        <span class="text-xs text-muted font-normal">{{ __('m08.states.not_connected') }}</span>
                                    @else
                                        {{ $fmt($step['count']) }}
                                    @endif
                                </div>
                                <div role="cell">
                                    @if ($step['pct'] === null)
                                        <span class="text-muted">—</span>
                                    @else
                                        <span>{{ $step['pct'] }}٪</span>
                                    @endif
                                    @if ($step['base'])
                                        <div class="text-xs text-muted">{{ __('m08.funnel.base.'.$step['base']) }}</div>
                                    @endif
                                </div>
                                <div role="cell" class="text-xs text-muted">
                                    @if (in_array($step['key'], ['sessions', 'leads'], true))
                                        —
                                    @elseif ($step['median'] === null)
                                        {{ __('m08.funnel.no_pairs') }}
                                    @else
                                        {{ __('m08.funnel.median.'.$step['key'], ['d' => RI::formatDays($step['median'])]) }}
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                @include('reports.partials.zero', ['hint' => __('m08.states.zero_funnel')])
            @endif
        </section>

        <section class="sf-card overflow-hidden" role="table" aria-label="{{ __('m08.funnel.stalls') }}">
            <div class="px-5 pt-4 pb-3">
                <h2 class="font-display text-base font-semibold">{{ __('m08.funnel.stalls') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('m08.funnel.stalls_hint') }}</p>
            </div>
            <div class="overflow-x-auto">
                <div class="min-w-[36rem]">
                    <div role="row" class="grid grid-cols-[minmax(0,1.2fr)_80px_minmax(0,1.4fr)_130px] gap-3 px-4 py-2.5 border-y border-line bg-[#FAF8F4] text-xs font-semibold text-muted">
                        @foreach (__('m08.funnel.stall_cols') as $label)<div role="columnheader">{{ $label }}</div>@endforeach
                        <div role="columnheader"><span class="sr-only">{{ __('m08.actions.open_records') }}</span></div>
                    </div>
                    @foreach ($data['stalls'] as $stall)
                        @php [$route, $params, $module] = $stall['link']; $allowed = $can($module); @endphp
                        <div role="row" class="grid grid-cols-[minmax(0,1.2fr)_80px_minmax(0,1.4fr)_130px] gap-3 items-center px-4 py-3 border-b border-[#EEEBE4] last:border-b-0 text-[13px]">
                            <div role="cell" class="font-semibold">{{ __('m08.funnel.stall.'.$stall['key']) }}</div>
                            <div role="cell" class="font-display font-semibold">{{ $fmt($stall['count']) }}</div>
                            <div role="cell" class="text-xs text-muted">{{ __('m08.funnel.detail.'.$stall['detail'][0], $stall['detail'][1] ?? []) }}</div>
                            <div role="cell">
                                @if ($allowed)
                                    <a href="{{ route($route, $params) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m08.actions.open_records') }}</a>
                                @else
                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled aria-disabled="true" title="{{ __('m08.why.no_module') }}">{{ __('m08.actions.open_records') }}</button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        @include('reports.partials.aside-card', [
            'title' => __('m08.funnel.defs'),
            'rows' => collect(__('m08.funnel.def'))->map(fn ($d) => [$d[0], $d[1]])->values()->all(),
            'note' => __('m08.funnel.defs_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.funnel.direct'),
            'rows' => [
                [__('m08.funnel.after_visit'), $fmt($data['direct']['after_visit'])],
                [__('m08.funnel.without_visit'), $fmt($data['direct']['without_visit'])],
            ],
            'note' => __('m08.funnel.direct_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.funnel.timing'),
            'rows' => [
                [__('m08.funnel.timing_metric'), __('m08.funnel.timing_metric_v')],
                [__('m08.funnel.timing_between'), __('m08.funnel.timing_between_v')],
            ],
            'note' => __('m08.funnel.timing_note'),
        ])
    </aside>
</div>
