{{-- M08 S04 فريق القبول (ص 48). من لا يملك صلاحية إدارية يرى صفّه وحده. --}}
@use('App\Services\Reports\ReportInsightService', 'RI')
@php
$fmt = fn ($n) => \Illuminate\Support\Number::format($n);
$cols = 'grid-cols-[minmax(7rem,1.2fr)_minmax(4.5rem,99px)_minmax(3.5rem,86px)_minmax(5.5rem,117px)_minmax(3.5rem,90px)_minmax(4.5rem,90px)_minmax(4rem,99px)]';
$a = $data['attention'];
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="sf-card overflow-hidden" role="table" aria-label="{{ __('m08.tabs.team') }}">
            <div class="m08-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="flex-1">{{ __('m08.team.note') }}</span></div>
            @if ($data['own_only'])
                <p class="px-5 pt-3 text-xs text-amber-700">{{ __('m08.team.own_only') }}</p>
            @endif
            @if ($hasData || $data['rows'] !== [])
                <div class="overflow-x-auto">
                    <div class="min-w-[40rem]">
                        <div role="row" class="grid {{ $cols }} gap-2 px-4 py-2.5 border-b border-line bg-[#FAF8F4] text-xs font-semibold text-muted">
                            @foreach (__('m08.team.cols') as $label)<div role="columnheader">{{ $label }}</div>@endforeach
                        </div>
                        @foreach ($data['rows'] as $row)
                            <div role="row" class="grid {{ $cols }} gap-2 items-center px-4 py-3 border-b border-[#EEEBE4] text-[13px]">
                                <div role="cell" class="font-semibold">{{ $row['name'] }}</div>
                                <div role="cell">{{ $row['branch'] }}</div>
                                <div role="cell" class="font-display font-semibold">{{ $fmt($row['workload']) }}</div>
                                <div role="cell">{{ RI::formatHm($row['median_response']) }}</div>
                                <div role="cell">{{ $row['unassigned'] }}</div>
                                <div role="cell"><span class="{{ $row['overdue'] > 0 ? 'text-red-700 font-semibold' : '' }}">{{ $row['overdue'] }}</span></div>
                                <div role="cell" class="font-display font-semibold">{{ $fmt($row['done']) }}</div>
                            </div>
                        @endforeach
                        @if ($data['unassigned'])
                            <div role="row" class="grid {{ $cols }} gap-2 items-center px-4 py-3 text-[13px]">
                                <div role="cell" class="font-semibold text-amber-700">{{ __('m08.team.unassigned') }}</div>
                                <div role="cell">—</div>
                                <div role="cell" class="font-display font-semibold">{{ $fmt($data['unassigned']['workload']) }}</div>
                                <div role="cell">—</div>
                                <div role="cell">
                                    @if ($data['unassigned']['unassigned'] > 0)
                                        <span class="sf-badge badge-amber">{{ $data['unassigned']['unassigned'] }}</span>
                                    @else 0 @endif
                                </div>
                                <div role="cell">—</div>
                                <div role="cell">—</div>
                            </div>
                        @endif
                    </div>
                </div>
            @else
                @include('reports.partials.zero')
            @endif
        </section>

        <section class="sf-card overflow-hidden">
            <div class="px-5 pt-4 pb-2">
                <h2 class="font-display text-base font-semibold">{{ __('m08.team.dist') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('m08.team.dist_hint', ['n' => $data['responded']]) }}</p>
            </div>
            @if ($data['responded'] > 0)
                <div class="px-5 pb-4">
                    @foreach ($data['buckets'] as $key => $b)
                        <div class="flex items-center gap-3 py-[7px]">
                            <span class="w-[150px] text-[13px]">{{ __('m08.team.buckets.'.$key) }}</span>
                            <div class="m08-track" role="presentation"><div class="m08-fill" style="width: {{ $b['width'] }}%"></div></div>
                            <span class="font-display w-[86px] text-left font-semibold">{{ $b['count'] }}</span>
                            <span class="text-xs text-muted w-[190px]">{{ $b['pct'] }}٪@if ($key === 'gt1d' && $b['count'] > 0) — {{ __('m08.team.needs_action') }}@endif</span>
                        </div>
                    @endforeach
                </div>
            @else
                @include('reports.partials.zero')
            @endif
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        @include('reports.partials.aside-card', [
            'title' => __('m08.team.meaning'),
            'rows' => [__('m08.team.m_workload'), __('m08.team.m_response'), __('m08.team.m_overdue')],
            'note' => __('m08.team.meaning_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.team.attention'),
            'rows' => [
                [__('m08.team.a_unassigned'), $fmt($a['unassigned']), $can('M02') ? route('leads.index', ['tab' => 'all', 'assignee' => 'none', 'outcome' => 'open']) : null],
                [__('m08.team.a_waiting'), $fmt($a['waiting_over_day']), $can('M02') ? route('leads.index', ['tab' => 'inquiries', 'view' => 'open']) : null],
                [__('m08.team.a_overdue'), $fmt($a['overdue']), $can('M02') ? route('leads.index', ['tab' => 'followups', 'view' => 'overdue']) : null],
            ],
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.team.limits'),
            'note' => __('m08.team.limits_note'),
        ])
    </aside>
</div>
