{{-- M08 S05 الزيارات (ص 49). الوحدة «موعد» في البطاقة الأولى و«فرصة» في الثانية — لا تُجمعان. --}}
@php
$fmt = fn ($n) => \Illuminate\Support\Number::format($n);
$c = $data['counts'];
$i = $data['impact'];
$qy = $data['quality'];
$d = $data['demand'];
$periodLabel = \App\Support\ReportScreen::periodLabel($filters);
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="sf-card overflow-hidden">
            <div class="m08-info"><x-icon name="info" class="w-4 h-4 shrink-0" />
                <span class="flex-1">{{ __('m08.visits.note', ['done' => $c['done'], 'opps' => $data['done_opps'], 'total' => $data['total']]) }}</span>
            </div>
            @if ($data['total'] > 0)
                <div class="p-5 grid grid-cols-2 sm:grid-cols-5 gap-3">
                    @foreach ($c as $key => $n)
                        <div class="m08-met">
                            <span class="text-xs text-muted">{{ __('m08.visits.statuses.'.$key) }}</span>
                            <span class="font-display text-[26px] font-semibold">{{ $fmt($n) }}</span>
                            <span class="text-xs text-muted">{{ __('m08.visits.unit') }}</span>
                        </div>
                    @endforeach
                </div>
            @else
                @include('reports.partials.zero')
            @endif
        </section>

        <section class="sf-card overflow-hidden">
            <div class="px-5 pt-4 pb-2">
                <h2 class="font-display text-base font-semibold">{{ __('m08.visits.impact') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('m08.visits.impact_hint', ['period' => $periodLabel]) }}</p>
            </div>
            @if ($i['visited'] + $i['not_visited'] > 0)
                <div class="px-5 pb-4">
                    @foreach ([['visited', $i['visited'], $i['visited_applied'], $i['visited_pct']], ['not_visited', $i['not_visited'], $i['not_visited_applied'], $i['not_visited_pct']]] as [$key, $n, $applied, $pct])
                        <div class="flex flex-wrap items-center gap-3 py-[7px]">
                            <span class="w-[150px] text-[13px]">{{ __('m08.visits.'.$key) }}</span>
                            <div class="m08-track" role="presentation"><div class="m08-fill" style="width: {{ round($n / $i['max'] * 100, 2) }}%"></div></div>
                            <span class="font-display w-[60px] text-left font-semibold">{{ $fmt($n) }}</span>
                            <span class="text-xs text-muted w-[190px]">{{ __('m08.visits.reached', ['n' => $applied, 'pct' => $pct === null ? '—' : $pct.'٪']) }}</span>
                        </div>
                    @endforeach
                    <p class="mt-2 text-xs text-muted leading-[1.8]">{{ __('m08.visits.impact_note') }}</p>
                </div>
            @else
                @include('reports.partials.zero')
            @endif
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        @include('reports.partials.aside-card', [
            'title' => __('m08.visits.demand'),
            'rows' => [
                [__('m08.visits.top_days'), $d['top_days'] ? implode(' و', $d['top_days']) : '—'],
                [__('m08.visits.top_hours'), $d['top_hour'] === null ? '—' : sprintf('%02d:00 – %02d:00', $d['top_hour'], $d['top_hour'] + 2), null, 'bidi-ltr'],
                [__('m08.visits.occupancy'), __('m08.visits.occupancy_v')],
            ],
            'button' => $can('M03') ? [__('m08.visits.open_availability'), route('visits.index', ['tab' => 'availability'])] : null,
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.visits.quality'),
            'rows' => [
                [__('m08.visits.no_show_rate'), $qy['no_show_pct'] === null ? '—' : __('m08.visits.no_show_v', ['pct' => $qy['no_show_pct'].'٪'])],
                [__('m08.visits.late_cancel', ['hours' => $qy['cancellation_hours']]), __('m08.visits.late_cancel_v', ['n' => $qy['late_cancels']])],
                [__('m08.visits.with_result'), __('m08.visits.with_result_v', ['n' => $qy['with_result'], 'total' => $qy['past']])],
            ],
            'note' => __('m08.visits.quality_note'),
        ])
        @include('reports.partials.aside-card', [
            'title' => __('m08.visits.unit_title'),
            'note' => __('m08.visits.unit_note'),
        ])
    </aside>
</div>
