{{-- M08 S07 المقاعد والرسوم (ص 51). لقطة من M05: المتاح = السعة − المسجلون − الحجوزات الفعالة. --}}
@php
$fmt = fn ($n) => \Illuminate\Support\Number::format($n);
$cols = 'grid-cols-[minmax(0,1fr)_80px_80px_100px_80px_minmax(0,1.6fr)]';
$currency = \App\Services\CurrencyService::symbol((string) app(\App\Services\SettingService::class)->get(auth()->user()->organization, 'currency'));
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="sf-card overflow-hidden" role="table" aria-label="{{ __('m08.seats.title') }}">
            <div class="px-5 pt-4 pb-3">
                <h2 class="font-display text-base font-semibold">{{ __('m08.seats.title') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ __('m08.seats.hint') }}</p>
            </div>
            @if ($data['rows'] !== [])
                <div class="overflow-x-auto">
                    <div class="min-w-[44rem]">
                        <div role="row" class="grid {{ $cols }} gap-3 px-4 py-2.5 border-y border-line bg-[#FAF8F4] text-xs font-semibold text-muted">
                            @foreach (__('m08.seats.cols') as $label)<div role="columnheader">{{ $label }}</div>@endforeach
                        </div>
                        @foreach ($data['rows'] as $row)
                            <div role="row" class="grid {{ $cols }} gap-3 items-center px-4 py-3 border-b border-[#EEEBE4] last:border-b-0 text-[13px]">
                                <div role="cell" class="font-semibold">{{ $row['grade'] }}</div>
                                <div role="cell" class="font-display">{{ $fmt($row['approved']) }}</div>
                                <div role="cell" class="font-display">{{ $fmt($row['enrolled']) }}</div>
                                <div role="cell" class="font-display">{{ $fmt($row['holds']) }}</div>
                                <div role="cell" class="font-display font-semibold {{ $row['available'] < 0 ? 'text-red-700' : '' }}">{{ $fmt($row['available']) }}</div>
                                <div role="cell">
                                    <div class="m08-track" role="presentation">
                                        <div class="h-full bg-primary" style="width: {{ $row['w_enrolled'] }}%"></div>
                                        <div class="h-full bg-amber-500" style="width: {{ $row['w_holds'] }}%"></div>
                                    </div>
                                    <div class="mt-1 text-xs text-muted">{{ __('m08.seats.bar', ['e' => $row['enrolled'], 'h' => $row['holds'], 'a' => $row['available']]) }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                @include('reports.partials.zero')
            @endif
        </section>

        @php $sched = $data['fee_schedule'] ?? null; @endphp
        <section class="sf-card overflow-hidden" aria-label="{{ __('m08.seats.fees') }}">
            <div class="px-5 pt-4 pb-3">
                <h2 class="font-display text-base font-semibold">{{ __('m08.seats.fees') }}</h2>
                <p class="mt-1 text-xs text-muted">{{ $sched ? __('m08.seats.fees_hint_schedule', ['label' => $sched['label']]) : __('m08.seats.fees_hint') }}</p>
            </div>
            @if ($sched)
                {{-- الدورية من دليل الرسوم المعتمد في M05 (fee_schedule_items.periodicity). --}}
                @if ($sched['items'] === [])
                    <p class="px-5 pb-5 text-sm text-muted">{{ __('m08.seats.no_fees') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table min-w-[36rem]">
                            <thead><tr>@foreach (__('m08.seats.schedule_cols') as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($sched['items'] as $item)
                                    <tr>
                                        <td class="font-semibold">{{ $item['name'] }}</td>
                                        <td class="font-display whitespace-nowrap">
                                            @if ($item['amount_min'] === null)
                                                <span class="text-muted">{{ __('m08.seats.amount_missing') }}</span>
                                            @elseif ($item['amount_min'] === $item['amount_max'])
                                                {{ $fmt($item['amount_min']) }} {{ $currency }}
                                            @else
                                                {{ $fmt($item['amount_min']) }} – {{ $fmt($item['amount_max']) }} {{ $currency }}
                                            @endif
                                        </td>
                                        <td>{{ $item['periodicity_label'] }}</td>
                                        <td>{{ $item['scope_label'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @elseif ($data['fees'] === [])
                <p class="px-5 pb-5 text-sm text-muted">{{ __('m08.seats.no_fees') }}</p>
            @else
                {{-- لا إصدار معتمد لدليل الرسوم: جدول الرسوم القديم لا يحفظ الدورية، فالعمود «النوع» بصدق. --}}
                <div class="overflow-x-auto">
                    <table class="sf-table min-w-[36rem]">
                        <thead><tr>@foreach (__('m08.seats.fee_cols') as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($data['fees'] as $fee)
                                <tr>
                                    <td class="font-semibold">{{ $fee['name'] }}</td>
                                    <td class="font-display">{{ $fmt($fee['amount']) }} {{ $currency }}</td>
                                    <td>{{ $fee['kind_label'] }}</td>
                                    <td>{{ collect([$fee['grade'] ?: __('m08.seats.all_grades'), $fee['branch'] ?? __('m08.filters.all_branches'), $fee['year']])->filter()->implode(' · ') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        @include('reports.partials.aside-card', [
            'title' => __('m08.seats.where'),
            'rows' => [
                [__('m08.seats.highest'), $data['highest'] ? __('m08.seats.seats_n', ['grade' => $data['highest']['grade'], 'n' => $data['highest']['available']]) : '—'],
                [__('m08.seats.lowest'), $data['lowest'] ? __('m08.seats.seats_n', ['grade' => $data['lowest']['grade'], 'n' => $data['lowest']['available']]) : '—'],
                [__('m08.seats.expiring'), $fmt($data['holds_expiring']), $can('M05') ? route('seats.index', ['tab' => 'reservations']) : null],
            ],
            'button' => $can('M05') ? [__('m08.seats.open_matrix'), route('seats.index', ['tab' => 'capacity'])] : null,
        ])
        @include('reports.partials.aside-card', ['title' => __('m08.seats.limits'), 'note' => __('m08.seats.limits_note')])
        @include('reports.partials.aside-card', ['title' => __('m08.seats.hidden'), 'note' => __('m08.seats.hidden_note')])
    </aside>
</div>
