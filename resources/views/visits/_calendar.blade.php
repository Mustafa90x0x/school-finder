{{-- M03 S01 — التقويم: أسبوع / يوم بالساعات، أو شهر --}}
@if (! $hasAnyVisit)
    <x-card>
        <x-state-empty icon="calendar" :title="__('messages.visits.calendar.empty_title')" :hint="__('messages.visits.calendar.empty_hint')">
            <x-slot name="actions">
                <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-open-book')">{{ __('messages.visits.book.button') }}</button>
            </x-slot>
        </x-state-empty>
    </x-card>
@else
    <section class="sf-card overflow-hidden" aria-label="{{ __('messages.visits.calendar.grid_label') }}">
        @if ($view === 'month')
            @php $weekdayHeads = $monthWeeks->first() ?? collect(); @endphp
            <div class="overflow-x-auto">
                <div class="sf-month" role="grid">
                    <div class="contents" role="row">
                        @foreach ($weekdayHeads as $head)
                            <div class="sf-month-head" role="columnheader">{{ $head['date']->translatedFormat('l') }}</div>
                        @endforeach
                    </div>
                    @foreach ($monthWeeks as $week)
                        <div class="contents" role="row">
                            @foreach ($week as $day)
                                @php $inMonth = $day['date']->month === $date->month; @endphp
                                <div role="gridcell" class="sf-month-cell {{ $inMonth ? '' : 'is-out' }} {{ ! $day['isWorkDay'] || $day['isClosed'] ? 'is-off' : '' }} {{ $day['isToday'] ? 'is-today' : '' }}">
                                    <div class="flex items-center justify-between gap-1">
                                        <a href="{{ $navUrl(['view' => 'day', 'date' => $day['key']]) }}" class="text-sm font-bold hover:text-primary-700">{{ $day['date']->format('j') }}</a>
                                        @if ($day['isToday'])
                                            <span class="sf-cal-pill is-today">{{ __('messages.visits.calendar.today_pill') }}</span>
                                        @elseif ($day['isClosed'])
                                            <span class="sf-cal-pill">{{ __('messages.visits.calendar.closed') }}</span>
                                        @endif
                                    </div>
                                    <ul class="mt-1.5 space-y-1">
                                        @foreach ($day['visits']->take(3) as $visit)
                                            <li>
                                                <a href="{{ route('visits.show', $visit) }}" class="sf-appt-mini sf-appt-{{ $visit->display_status }} {{ isset($visitConflicts[$visit->id]) ? 'is-conflict' : '' }}" @isset($visitConflicts[$visit->id]) title="{{ __('fx_leads.visits.conflict_'.$visitConflicts[$visit->id]) }}" @endisset
                                                        aria-label="{{ __('messages.visits.dialog.open', ['name' => $visit->opportunity?->contact_name]) }}">
                                                    <span class="font-bold">{{ $visit->scheduled_at->format('H:i') }}</span>
                                                    <span class="truncate">{{ $visit->opportunity?->contact_name }}</span>
                                                    <span class="ms-auto shrink-0 font-semibold">{{ $visit->display_status_label }}</span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if ($day['visits']->count() > 3)
                                        <a href="{{ $navUrl(['view' => 'day', 'date' => $day['key']]) }}" class="mt-1 inline-block text-[11px] font-semibold text-primary-700 hover:underline">
                                            {{ __('messages.visits.calendar.more', ['count' => $day['visits']->count() - 3]) }}
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        @else
            @php
                $cols = $columns->count();
                $rows = count($hours);
            @endphp
            <div class="overflow-x-auto">
                <div class="sf-cal {{ $view === 'day' ? 'is-day' : '' }}" style="--cols: {{ max(1, $cols) }}" role="grid" aria-readonly="true">
                    {{-- صف الرأس --}}
                    <div class="sf-cal-corner" style="grid-row: 1; grid-column: 1" role="columnheader">
                        <span class="sr-only">{{ __('messages.visits.calendar.time_col') }}</span>
                    </div>
                    @foreach ($columns as $c => $day)
                        @php($dayOff = $day['isClosed'] || ! $day['isWorkDay'])
                        <div class="sf-cal-head {{ $dayOff ? 'is-off' : '' }}" style="grid-row: 1; grid-column: {{ $c + 2 }}" role="columnheader">
                            <div class="flex items-center gap-2">
                                <span class="text-base font-bold">{{ $day['date']->translatedFormat('l') }}</span>
                                @if ($dayOff)
                                    <span class="sf-cal-pill">{{ __('messages.visits.calendar.closed') }}</span>
                                @elseif ($day['isToday'])
                                    <span class="sf-cal-pill is-today">{{ __('messages.visits.calendar.today_pill') }}</span>
                                @endif
                            </div>
                            <div class="mt-0.5 text-xs text-muted">
                                {{ $day['date']->translatedFormat('j F') }} ·
                                @if ($dayOff)
                                    {{ __('messages.visits.calendar.booking_stopped') }}
                                @elseif ($day['capacity'] !== null)
                                    {{ __('messages.visits.calendar.capacity', ['booked' => $day['booked'], 'cap' => $day['capacity']]) }}
                                @else
                                    <span title="{{ __('messages.visits.calendar.capacity_pending') }}">{{ __('messages.visits.calendar.booked_only', ['count' => $day['booked']]) }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach

                    {{-- يوم مغلق (عطلة أسبوعية أو إيقاف حجز): خلية واحدة على كل الساعات «إجازة الفرع · الحجز موقوف لهذا اليوم»؛
                         وما بقي فيه من موعد قائم يظهر فوقها موسومًا «تعارض» (fx3-leads ص 12). --}}
                    @foreach ($columns as $c => $day)
                        @if ($day['isClosed'] || ! $day['isWorkDay'])
                            <div class="sf-cal-closed" style="grid-row: 2 / span {{ $rows }}; grid-column: {{ $c + 2 }}" role="gridcell">
                                <span class="font-semibold">{{ __('messages.visits.calendar.closed_title') }}</span>
                                <span>{{ __('messages.visits.calendar.closed_hint') }}</span>
                            </div>
                        @endif
                    @endforeach

                    {{-- صفوف الساعات --}}
                    @foreach ($hours as $r => $hour)
                        <div class="sf-cal-time" style="grid-row: {{ $r + 2 }}; grid-column: 1" role="rowheader">{{ sprintf('%02d:00', $hour) }}</div>
                        @foreach ($columns as $c => $day)
                            @php($cellVisits = $day['visits']->filter(fn ($v) => $v->scheduled_at->hour === $hour))
                            @continue(($day['isClosed'] || ! $day['isWorkDay']) && $cellVisits->isEmpty())
                            <div class="sf-cal-cell {{ $day['isClosed'] || ! $day['isWorkDay'] ? 'is-over-closed' : '' }}" style="grid-row: {{ $r + 2 }}; grid-column: {{ $c + 2 }}" role="gridcell">
                                @foreach ($cellVisits as $visit)
                                    @php($conflict = $visitConflicts[$visit->id] ?? null)
                                    <a href="{{ route('visits.show', $visit) }}" class="sf-appt sf-appt-{{ $visit->display_status }} {{ $conflict ? 'is-conflict' : '' }}"
                                            aria-label="{{ __('messages.visits.dialog.open', ['name' => $visit->opportunity?->contact_name]) }} — {{ $visit->scheduled_at->format('H:i') }} — {{ $visit->display_status_label }}@if ($conflict) — {{ __('fx_leads.visits.conflict_'.$conflict) }}@endif">
                                        <span class="sf-appt-time">{{ $visit->scheduled_at->format('H:i') }}</span>
                                        <span class="sf-appt-name">{{ $visit->opportunity?->contact_name }}</span>
                                        <span class="sf-appt-meta">{{ $visit->type_label }} · {{ $visit->responsible?->name ?? __('messages.visits.filters.unassigned') }}@if ($view === 'day' && $visit->location) · {{ $visit->location }}@endif</span>
                                        <span class="sf-appt-status">{{ $visit->display_status_label }}</span>
                                        @if ($conflict)<span class="sf-appt-conflict">{{ __('fx_leads.visits.conflict_'.$conflict) }}</span>@endif
                                    </a>
                                @endforeach
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </div>
        @endif

        {{-- دليل الحالات --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3.5">
            <ul class="flex flex-wrap items-center gap-x-5 gap-y-2" aria-label="{{ __('messages.visits.calendar.legend_label') }}">
                @foreach (\App\Services\VisitService::displayStatuses() as $status)
                    <li class="flex items-center gap-1.5 text-xs text-muted">
                        <span class="sf-legend-swatch sf-appt-{{ $status }}" aria-hidden="true"></span>
                        {{ __('messages.visits.display.' . $status) }}
                    </li>
                @endforeach
            </ul>
            <p class="text-xs text-muted">{{ __('messages.visits.calendar.legend_note') }}</p>
        </div>
    </section>
@endif
