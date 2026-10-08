{{-- M03 S04 — التوافر لفرع واحد: ساعات الأسبوع، إعدادات الموعد، الاستثناءات، المنسقون، إيقاف الحجز، التعارض المحسوب --}}
@php
    $b = $availBranch;
    $why = $canWrite ? null : __('m03.availability.no_permission');
    // fx-leads (ص 15): كل وقت معزول LTR والمدى بترتيب القراءة العربي — البداية ثم النهاية كما في التصميم.
    $range = fn ($from, $to) => new \Illuminate\Support\HtmlString('<span class="bidi-ltr">'.e($from).'</span> – <span class="bidi-ltr">'.e($to).'</span>');
    $hours = fn ($row) => $row && $row->is_open ? $range($row->opens_at, $row->closes_at) : __('m03.availability.closed');
@endphp

@if (! $b)
    <x-card><x-state-empty icon="building" :title="__('m03.availability.no_branch')" /></x-card>
@else
    @include('visits._session_log')

    @if ($availConflicts['total'] > 0)
        <div class="sf-card flex flex-wrap items-center gap-3 border-amber-500/40 bg-amber-100/40 px-5 py-3" role="alert">
            <x-icon name="alert" class="w-4 h-4 text-amber-700" />
            <div class="flex-1">
                <div class="text-sm font-semibold">{{ __('m03.availability.conflict_banner', ['n' => $availConflicts['total']]) }}</div>
                <div class="text-xs text-muted">{{ __('m03.availability.conflict_hint') }}</div>
            </div>
            <a href="{{ route('visits.index', ['tab' => 'list', 'when' => 'upcoming', 'branch' => $b->id]) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m03.availability.conflict_action') }}</a>
        </div>
    @endif

    <div class="sf-card flex items-start gap-3 px-5 py-4 text-sm">
        <x-icon name="info" class="mt-0.5 w-4 h-4 shrink-0 text-muted" />
        <p>{!! __('m03.availability.info') !!}</p>
    </div>

    @if (! $availConfigured)
        <x-card>
            <x-state-empty icon="clock" :title="__('m03.availability.empty_title')" :hint="__('m03.availability.empty_hint')">
                <x-slot name="actions">
                    <form method="POST" action="{{ route('visits.availability.setup') }}">
                        @csrf
                        <input type="hidden" name="branch_id" value="{{ $b->id }}">
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" @disabled(! $canWrite) @if ($why) title="{{ $why }}" @endif>{{ __('m03.availability.setup') }}</button>
                    </form>
                </x-slot>
            </x-state-empty>
        </x-card>
    @else
        <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1.8fr)_minmax(0,1fr)] gap-4 items-start">
            {{-- ساعات العمل الأسبوعية --}}
            <section class="sf-card overflow-hidden" aria-labelledby="m03-hours">
                <div class="flex items-center justify-between gap-3 px-5 pt-5 pb-3">
                    <h2 id="m03-hours" class="text-base font-bold font-display">{{ __('m03.availability.hours_title') }}</h2>
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('sf-open-week')" @disabled(! $canWrite) @if ($why) title="{{ $why }}" @endif>{{ __('m03.availability.edit_week') }}</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="sf-table w-full text-sm">
                        <thead><tr>@foreach ((array) __('m03.availability.cols') as $col)<th scope="col" class="text-right">{{ $col }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($availDays as $d)
                                @php $blocked = $d['open'] && $d['blocker']; @endphp
                                <tr>
                                    <td>
                                        <div class="font-semibold">{{ __('m03.weekdays.' . $d['weekday']) }}</div>
                                        <div class="text-xs text-muted">{{ $d['date']->translatedFormat('j F') }}</div>
                                    </td>
                                    <td class="whitespace-nowrap">{{ $hours($d['row']) }}</td>
                                    <td class="text-xs {{ $d['live']->isEmpty() ? 'text-muted' : '' }}">
                                        {{ trans_choice('m03.count.live', $d['live']->count(), ['n' => $d['live']->count()]) }}@if ($d['live']->isNotEmpty()) · {{ $d['live']->take(5)->map(fn ($v) => ($v->scheduled_at->isSameDay($d['date']) ? '' : $v->scheduled_at->translatedFormat('j F') . ' ') . $v->scheduled_at->format('H:i'))->implode(' · ') }}@endif
                                    </td>
                                    <td><span class="sf-badge {{ $d['open'] ? 'badge-green' : 'badge-gray' }}">{{ $d['open'] ? __('m03.availability.open') : __('m03.availability.closed') }}</span></td>
                                    <td>
                                        <form method="POST" action="{{ route('visits.availability.day', $d['weekday']) }}">
                                            @csrf
                                            <input type="hidden" name="branch_id" value="{{ $b->id }}">
                                            <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm" @disabled($blocked || ! $canWrite)
                                                    @if ($blocked || $why) title="{{ $blocked ? $d['blocker'] : $why }}" @endif>
                                                {{ $d['open'] ? __('m03.availability.close_day') : __('m03.availability.reopen') }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- إعدادات الموعد --}}
            <section class="sf-card p-5" aria-labelledby="m03-settings">
                <h2 id="m03-settings" class="text-base font-bold font-display">{{ __('m03.availability.settings_title') }}</h2>
                <dl class="mt-3 divide-y divide-line text-sm">
                    <div class="flex items-center justify-between gap-3 py-2"><dt class="text-muted">{{ __('m03.availability.duration') }}</dt><dd class="font-semibold">{{ $availDuration !== null ? __('m03.availability.minutes', ['n' => $availDuration]) : __('m03.availability.duration_pending') }}</dd></div>
                    <div class="flex items-center justify-between gap-3 py-2"><dt class="text-muted">{{ __('m03.availability.buffer') }}</dt><dd class="font-semibold">{{ $availBuffer !== null ? __('m03.availability.minutes', ['n' => $availBuffer]) : __('m03.availability.buffer_pending') }}</dd></div>
                    <div class="flex items-center justify-between gap-3 py-2"><dt class="text-muted">{{ __('m03.availability.horizon') }}</dt><dd class="font-semibold">{{ $availHorizon !== null ? __('m03.availability.days', ['n' => $availHorizon]) : __('m03.availability.horizon_pending') }}</dd></div>
                    <div class="flex items-center justify-between gap-3 py-2"><dt class="text-muted">{{ __('m03.availability.types') }}</dt><dd class="font-semibold text-end">{{ collect(\App\Services\VisitService::types())->map(fn ($t) => __('messages.visits.types.' . $t))->implode(' · ') }}</dd></div>
                    <div class="flex items-center justify-between gap-3 py-2">
                        <dt class="text-muted">{{ __('m03.availability.capacity') }}</dt>
                        <dd class="flex items-center gap-2">
                            @php
                                $cap = $availSettings->concurrent_capacity;
                                $downOk = $canWrite && $cap !== null && $cap - 1 >= $availFloor;
                            @endphp
                            <form method="POST" action="{{ route('visits.availability.capacity') }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="branch_id" value="{{ $b->id }}">
                                <input type="hidden" name="capacity" value="{{ max(0, ($cap ?? $availFloor) - 1) }}">
                                <button type="submit" class="sf-icon-btn" aria-label="{{ __('m03.availability.capacity_down') }}" @disabled(! $downOk)
                                        @if (! $downOk) title="{{ $why ?? __('m03.availability.capacity_down_off', ['floor' => $availFloor]) }}" @endif>−</button>
                            </form>
                            <span class="min-w-8 text-center text-lg font-bold font-display">{{ $cap ?? '—' }}</span>
                            <form method="POST" action="{{ route('visits.availability.capacity') }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="branch_id" value="{{ $b->id }}">
                                <input type="hidden" name="capacity" value="{{ $cap === null ? $availFloor : $cap + 1 }}">
                                <button type="submit" class="sf-icon-btn" aria-label="{{ __('m03.availability.capacity_up') }}" @disabled(! $canWrite) @if ($why) title="{{ $why }}" @endif>+</button>
                            </form>
                        </dd>
                    </div>
                </dl>
                <p class="mt-2 text-xs text-muted">
                    {{ $cap === null ? __('m03.availability.capacity_unset') : trans_choice('m03.count.concurrent', $cap, ['n' => $cap]) }}
                    · {{ __('m03.availability.capacity_floor', ['floor' => $availFloor]) }}
                </p>
                <p class="mt-2 text-xs text-muted">
                    {{ __('m03.availability.rules_hint') }}
                    <a href="{{ route('settings.index', ['tab' => 'visits']) }}" class="font-semibold text-primary-700 hover:underline">{{ __('m03.availability.rules_link') }}</a>
                </p>
            </section>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.7fr)] gap-4 items-start">
            {{-- الفترات المستثناة --}}
            <section class="sf-card overflow-hidden" aria-labelledby="m03-exc">
                <div class="px-5 pt-5 pb-3"><h2 id="m03-exc" class="text-base font-bold font-display">{{ __('m03.availability.exceptions_title') }}</h2></div>
                @if ($availExceptions->isEmpty())
                    <x-state-empty icon="calendar" :title="__('m03.availability.exc_empty_title')" :hint="__('m03.availability.exc_empty_hint')" class="!py-8" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead><tr>@foreach ((array) __('m03.availability.exc_cols') as $col)<th scope="col" class="text-right">{{ $col }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($availExceptions as ['model' => $e, 'weekdayOpen' => $wOpen])
                                    @php $dayName = __('m03.weekdays.' . \App\Services\VisitAvailabilityService::weekdayOf(\Illuminate\Support\Carbon::parse($e->date))); @endphp
                                    <tr>
                                        <td>
                                            <div class="font-semibold">{{ $e->date->translatedFormat('j F Y') }}</div>
                                            <div class="text-xs text-muted">{{ $wOpen ? __('m03.availability.day_open', ['day' => $dayName]) : __('m03.availability.day_closed_anyway', ['day' => $dayName]) }}</div>
                                        </td>
                                        <td>{{ $e->reason }}</td>
                                        <td class="whitespace-nowrap">{{ $e->isFullDay() ? __('m03.availability.full_day') : $range($e->starts_at, $e->ends_at) }}</td>
                                        <td>
                                            <form method="POST" action="{{ route('visits.availability.exceptions.destroy', $e) }}" x-data
                                                  @submit="if (! confirm(@js(__('m03.availability.delete_confirm', ['date' => $e->date->translatedFormat('j F Y')])))) $event.preventDefault()">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm" @disabled(! $canWrite) @if ($why) title="{{ $why }}" @endif>{{ __('m03.availability.delete') }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- منسقو المواعيد --}}
            <section class="sf-card overflow-hidden" aria-labelledby="m03-coord">
                <div class="flex items-start justify-between gap-3 px-5 pt-5 pb-3">
                    <div>
                        <h2 id="m03-coord" class="text-base font-bold font-display">{{ __('m03.availability.coord_title') }}</h2>
                        <p class="mt-1 text-xs text-muted">{{ __('m03.availability.coord_hint') }}</p>
                    </div>
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm shrink-0" x-data @click="$dispatch('sf-open-coordinator', { user: '' })" @disabled(! $canWrite) @if ($why) title="{{ $why }}" @endif>{{ __('m03.availability.coord_add') }}</button>
                </div>
                @if ($availCoordinators->isEmpty())
                    <p class="px-5 pb-5 text-sm text-muted">{{ __('m03.availability.coord_empty') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead><tr>@foreach ((array) __('m03.availability.coord_cols') as $col)<th scope="col" class="text-right">{{ $col }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($availCoordinators as $c)
                                    <tr>
                                        <td class="font-semibold whitespace-nowrap">{{ $c['user']->name }}</td>
                                        <td class="whitespace-nowrap">{{ $b->name }}</td>
                                        <td class="whitespace-nowrap">
                                            {{ $c['capacity'] !== null ? trans_choice('m03.count.concurrent', $c['capacity'], ['n' => $c['capacity']]) : __('m03.availability.coord_unset') }}
                                            <div class="text-xs text-muted">{{ __('m03.availability.coord_peak', ['n' => $c['peak']]) }}</div>
                                        </td>
                                        <td class="text-xs">
                                            {{ trans_choice('m03.count.live', $c['live']->count(), ['n' => $c['live']->count()]) }}@if ($c['live']->isNotEmpty()) · {!! $c['live']->take(3)->map(fn ($v) => '<span class="whitespace-nowrap">'.e(\App\Support\VisitPresenter::when($v->scheduled_at)).'</span>')->implode(' · ') !!}@endif
                                        </td>
                                        <td>
                                            <div class="flex flex-col items-start gap-1.5">
                                                <span class="sf-badge {{ $c['accepting'] ? 'badge-green' : 'badge-amber' }}">{{ $c['accepting'] ? __('m03.availability.coord_accepting') : __('m03.availability.coord_not_accepting') }}</span>
                                                @if ($c['configured'])
                                                    <form method="POST" action="{{ route('visits.availability.coordinators.update', $c['row']) }}">
                                                        @csrf @method('PATCH')
                                                        <input type="hidden" name="accepting_new" value="{{ $c['accepting'] ? 0 : 1 }}">
                                                        <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm" @disabled(! $canWrite) @if ($why) title="{{ $why }}" @endif>
                                                            {{ $c['accepting'] ? __('m03.availability.coord_pause') : __('m03.availability.coord_resume') }}
                                                        </button>
                                                    </form>
                                                @else
                                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('sf-open-coordinator', { user: '{{ $c['user']->id }}' })" @disabled(! $canWrite) @if ($why) title="{{ $why }}" @endif>{{ __('m03.availability.coord_configure') }}</button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        {{-- إيقاف الحجز للفرع --}}
        @php $paused = $availSettings->isPaused(); @endphp
        <section class="sf-card flex flex-wrap items-center justify-between gap-4 p-5" aria-labelledby="m03-pause">
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <h2 id="m03-pause" class="text-base font-bold font-display">{{ __('m03.availability.pause_title') }}</h2>
                    <span class="sf-badge {{ $paused ? 'badge-amber' : 'badge-green' }}">{{ $paused ? __('m03.availability.paused') : __('m03.availability.not_paused') }}</span>
                </div>
                <p class="mt-1 text-xs text-muted">{!! __('m03.availability.pause_text', ['n' => e($availLive)]) !!}</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('visits.index', ['tab' => 'list', 'branch' => $b->id]) }}" class="sf-btn sf-btn-secondary">{{ __('m03.availability.open_list') }}</a>
                <form method="POST" action="{{ route('visits.availability.pause') }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="branch_id" value="{{ $b->id }}">
                    <input type="hidden" name="paused" value="{{ $paused ? 0 : 1 }}">
                    <button type="submit" class="sf-btn sf-btn-primary" @disabled(! $canWrite) @if ($why) title="{{ $why }}" @endif>{{ $paused ? __('m03.availability.resume') : __('m03.availability.pause') }}</button>
                </form>
            </div>
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
            {{-- التعارض — محسوب --}}
            <section class="sf-card p-5" aria-labelledby="m03-conf">
                <h2 id="m03-conf" class="text-base font-bold font-display">{{ __('m03.availability.conf_title') }}</h2>
                <dl class="mt-3 divide-y divide-line text-sm">
                    @foreach (['coordinator_conflicts', 'over_branch', 'off_availability', 'peak', 'live', 'open_days'] as $k)
                        {{-- fx3-leads: موعد قائم في يوم مغلق/خارج الساعات/فترة مستثناة — صفٌّ يظهر حين يقع فقط، بأوقاته --}}
                        @continue($k === 'off_availability' && empty($availConflicts[$k]))
                        <div class="flex items-start justify-between gap-3 py-2">
                            <dt class="{{ $k === 'off_availability' ? 'text-red-700' : 'text-muted' }}">
                                {{ $k === 'off_availability' ? __('fx_leads.visits.off_availability') : __('m03.availability.conf.' . $k) }}
                                @if ($k === 'off_availability' && ! empty($availOffVisits))
                                    <span class="block text-xs text-muted">{{ $availOffVisits->map(fn ($v) => $v->scheduled_at->translatedFormat('l j F').' '.$v->scheduled_at->format('H:i'))->implode(' · ') }} — {{ __('fx_leads.visits.off_availability_hint') }}</span>
                                @endif
                            </dt>
                            <dd class="font-semibold {{ $k === 'off_availability' ? 'text-red-700' : '' }}">{{ Number::format($availConflicts[$k]) }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-3 text-xs text-muted">{{ __('m03.availability.conf_note') }}</p>
            </section>

            {{-- من يملك ماذا --}}
            <section class="sf-card p-5" aria-labelledby="m03-owners">
                <h2 id="m03-owners" class="text-base font-bold font-display">{{ __('m03.availability.owners_title') }}</h2>
                <dl class="mt-3 divide-y divide-line text-sm">
                    @foreach ((array) __('m03.availability.owners') as [$k, $v])
                        <div class="flex items-center justify-between gap-3 py-2"><dt class="text-muted">{{ $k }}</dt><dd class="font-semibold text-end">{{ $v }}</dd></div>
                    @endforeach
                </dl>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ route('visits.index', ['tab' => 'list', 'branch' => $b->id]) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m03.availability.go_list') }}</a>
                    <a href="{{ route('team.index') }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m03.availability.go_team') }}</a>
                </div>
            </section>
        </div>

    @endif

    @include('visits._availability_dialogs')
@endif
