{{-- M03 S02 — قائمة الزيارات: العروض بعدّاداتها، مرشحات، صفوف بإجراءاتها وأسباب المنع، وثلاث بطاقات --}}
@php
    $listUrl = fn (array $p) => route('visits.index', array_filter(array_merge($query, ['tab' => 'list', 'page' => null], $p), fn ($v) => $v !== null && $v !== ''));
    $total = $visits->total();
@endphp

@include('visits._session_log')

<nav class="flex flex-wrap items-center gap-2" aria-label="{{ __('m03.list.views_label') }}">
    @foreach (\App\Http\Controllers\VisitController::LIST_VIEWS as $v)
        <a href="{{ $listUrl(['when' => $v === 'all' ? null : $v]) }}"
           class="sf-chip {{ $segment === $v ? 'sf-chip-active' : '' }}" aria-pressed="{{ $segment === $v ? 'true' : 'false' }}">
            {{ __('m03.list.views.' . $v) }}
            <span class="sf-chip-count">{{ Number::format($listViews[$v]) }}</span>
        </a>
    @endforeach
</nav>

<div class="flex flex-wrap items-center justify-between gap-3">
    @include('visits._filters')
    <span class="text-sm text-muted" aria-live="polite">{{ trans_choice('m03.count.appointments', $total, ['n' => Number::format($total)]) }}</span>
</div>

<div class="sf-card flex items-start gap-3 px-5 py-4 text-sm">
    <x-icon name="info" class="mt-0.5 w-4 h-4 shrink-0 text-muted" />
    <p>{!! __('m03.list.info') !!}</p>
</div>

<section class="sf-card overflow-hidden" aria-label="{{ __('messages.visits.tabs.list') }}">
    @if ($visits->isEmpty())
        @if ($hasFilters)
            <x-state-filtered-empty :title="__('m03.list.no_results_title')" :hint="__('m03.list.no_results_hint')">
                <x-slot name="actions">
                    <a href="{{ route('visits.index', array_filter(['tab' => 'list', 'when' => $segment === 'all' ? null : $segment])) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('messages.common.clear_filters') }}</a>
                </x-slot>
            </x-state-filtered-empty>
        @else
            <x-state-empty icon="calendar" :title="__('m03.list.empty_title')" :hint="__('m03.list.empty_hint')" />
        @endif
    @else
        <div class="overflow-x-auto">
            <table class="sf-table m03-list w-full text-sm">
                <thead>
                    <tr>
                        @foreach (['no', 'when', 'guardian', 'type', 'branch', 'coordinator', 'status', 'attendance'] as $col)
                            <th scope="col" class="text-right">{{ __('m03.list.cols.' . $col) }}</th>
                        @endforeach
                    </tr>
                </thead>
                @foreach ($visits as $visit)
                    @php
                        $states = \App\Services\VisitService::actionStates($visit);
                        $display = $visit->display_status;
                        $opp = $visit->opportunity;
                        $acts = [];
                        foreach (['confirm', 'attend', 'no_show', 'reschedule', 'cancel'] as $key) {
                            $ok = $states[$key]['ok'] && $canWrite;
                            $acts[$key] = ['ok' => $ok, 'why' => $canWrite ? $states[$key]['why'] : __('m03.actions.no_permission')];
                        }
                        $blocked = collect($acts)->filter(fn ($a) => ! $a['ok'])->map(fn ($a, $k) => __('m03.actions.' . $k) . ': ' . $a['why'])->implode(' · ');
                        $payload = [
                            'no' => $visit->reference,
                            'when' => \App\Support\VisitPresenter::when($visit->scheduled_at),
                            'date' => $visit->scheduled_at->isPast() ? now()->format('Y-m-d') : $visit->scheduled_at->format('Y-m-d'),
                            'slots' => route('visits.slots', $visit),
                            'reschedule' => route('visits.reschedule', $visit),
                            'cancel' => route('visits.cancel', $visit),
                        ];
                    @endphp
                    <tbody class="m03-row">
                        <tr>
                            <td><a href="{{ route('visits.show', $visit) }}" class="bidi-ltr font-semibold text-primary-700 hover:underline">{{ $visit->reference }}</a></td>
                            <td>
                                <span class="font-semibold">{{ \App\Support\VisitPresenter::when($visit->scheduled_at) }}</span>
                                @if ($visit->previous_scheduled_at)
                                    <div class="text-xs text-muted">{{ __('m03.list.was', ['when' => \App\Support\VisitPresenter::when($visit->previous_scheduled_at)]) }}</div>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('leads.show', ['opportunity' => $visit->opportunity_id, 'tab' => 'overview']) }}" class="font-semibold text-ink hover:text-primary-700">{{ $opp?->contact_name }}</a>
                                <div class="text-xs text-muted">
                                    {{ $opp?->first_name ? __('m03.list.child', ['name' => $opp->first_name]) : __('m03.list.child_unknown') }}
                                    · {{ $opp?->grade ?: __('m03.list.grade_unknown') }}
                                </div>
                            </td>
                            <td>{{ $visit->type_label }}</td>
                            <td>{{ $visit->branch?->name }}</td>
                            <td>{{ $visit->responsible?->name ?? __('messages.visits.filters.unassigned') }}</td>
                            <td><span class="sf-badge badge-{{ $visit->display_color }}">{{ $visit->display_status_label }}</span></td>
                            <td class="max-w-[14rem]">
                                @if ($display === 'done')
                                    <span>{{ __('m03.list.attended') }}</span>
                                    <div class="text-xs text-muted">
                                        @if ($visit->outcome_notes)
                                            {{ \Illuminate\Support\Str::limit($visit->outcome_notes, 90) }}
                                        @else
                                            <a href="{{ route('visits.show', $visit) }}" class="text-primary-700 hover:underline">{{ __('m03.list.outcome_pending') }}</a>
                                        @endif
                                    </div>
                                @elseif ($display === 'cancelled')
                                    <span class="text-muted">{{ __('m03.list.cancel_reason', ['reason' => $visit->cancel_reason ?: '—']) }}</span>
                                @elseif ($display === 'no_show')
                                    <span class="text-muted">{{ __('messages.visits.display.no_show') }}</span>
                                    <div class="text-xs text-muted">{{ __('m03.list.no_show_sub') }}</div>
                                @else
                                    <span class="text-muted">{{ __('m03.list.not_recorded') }}</span>
                                @endif
                            </td>
                        </tr>
                        <tr class="m03-actions-row">
                            <td colspan="8">
                                <div class="flex flex-wrap items-center gap-2">
                                    {{-- تأكيد --}}
                                    <form method="POST" action="{{ route('visits.confirm', $visit) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="sf-btn {{ $acts['confirm']['ok'] ? 'sf-btn-primary' : 'sf-btn-secondary' }}"
                                                @disabled(! $acts['confirm']['ok']) @if (! $acts['confirm']['ok']) title="{{ $acts['confirm']['why'] }}" @endif>{{ __('m03.actions.confirm') }}</button>
                                    </form>
                                    {{-- تسجيل الحضور --}}
                                    <form method="POST" action="{{ route('visits.attend', $visit) }}">
                                        @csrf
                                        <button type="submit" class="sf-btn sf-btn-secondary"
                                                @disabled(! $acts['attend']['ok']) @if (! $acts['attend']['ok']) title="{{ $acts['attend']['why'] }}" @endif>{{ __('m03.actions.attend') }}</button>
                                    </form>
                                    {{-- لم يحضر --}}
                                    <form method="POST" action="{{ route('visits.no_show', $visit) }}">
                                        @csrf
                                        <button type="submit" class="sf-btn sf-btn-secondary"
                                                @disabled(! $acts['no_show']['ok']) @if (! $acts['no_show']['ok']) title="{{ $acts['no_show']['why'] }}" @endif>{{ __('m03.actions.no_show') }}</button>
                                    </form>
                                    <button type="button" class="sf-btn sf-btn-secondary" x-data
                                            @click="$dispatch('sf-reschedule', @js($payload))"
                                            @disabled(! $acts['reschedule']['ok']) @if (! $acts['reschedule']['ok']) title="{{ $acts['reschedule']['why'] }}" @endif>{{ __('m03.actions.reschedule') }}</button>
                                    <button type="button" class="sf-btn sf-btn-secondary" x-data
                                            @click="$dispatch('sf-cancel-visit', @js($payload))"
                                            @disabled(! $acts['cancel']['ok']) @if (! $acts['cancel']['ok']) title="{{ $acts['cancel']['why'] }}" @endif>{{ __('m03.actions.cancel') }}</button>
                                </div>
                                @if ($blocked !== '')
                                    <p class="mt-2 text-xs text-muted">{{ __('m03.list.blocked', ['list' => $blocked]) }}</p>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                @endforeach
            </table>
        </div>
    @endif

    {{-- الترقيم: «1–6 من 21» + السابق/التالي (سبب التعطيل مع الزر) --}}
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3.5">
        <span class="text-sm text-muted">
            {{ $total === 0 ? __('m03.list.no_records') : __('m03.list.page', ['from' => $visits->firstItem(), 'to' => $visits->lastItem(), 'total' => $total]) }}
        </span>
        <span class="flex items-center gap-2">
            @if ($visits->onFirstPage())
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ __('m03.list.prev_off') }}">{{ __('m03.list.prev') }}</button>
            @else
                <a href="{{ $visits->previousPageUrl() }}" class="sf-btn sf-btn-secondary sf-btn-sm" rel="prev">{{ __('m03.list.prev') }}</a>
            @endif
            @if ($visits->hasMorePages())
                <a href="{{ $visits->nextPageUrl() }}" class="sf-btn sf-btn-secondary sf-btn-sm" rel="next">{{ __('m03.list.next') }}</a>
            @else
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ __('m03.list.next_off') }}">{{ __('m03.list.next') }}</button>
            @endif
        </span>
    </div>
</section>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <section class="sf-card p-5">
        <h2 class="text-base font-bold font-display">{{ __('m03.list.statuses_title') }}</h2>
        <dl class="mt-3 divide-y divide-line text-sm">
            @foreach ($statusCounts as $status => $n)
                <div class="flex items-center justify-between py-2"><dt class="text-muted">{{ __('messages.visits.display.' . $status) }}</dt><dd class="font-semibold">{{ Number::format($n) }}</dd></div>
            @endforeach
            <div class="flex items-center justify-between py-2"><dt class="text-muted">{{ __('m03.list.total') }}</dt><dd class="font-bold">{{ Number::format($statusTotal) }}</dd></div>
        </dl>
        <p class="mt-3 text-xs text-muted">{{ __('m03.list.statuses_note') }}</p>
    </section>

    <section class="sf-card p-5">
        <h2 class="text-base font-bold font-display">{{ __('m03.list.rules_title') }}</h2>
        <dl class="mt-3 divide-y divide-line text-sm">
            @foreach ((array) __('m03.list.rules') as [$k, $v])
                <div class="flex items-center justify-between gap-3 py-2"><dt class="text-muted">{{ $k }}</dt><dd class="font-semibold text-end">{{ $v }}</dd></div>
            @endforeach
        </dl>
        <p class="mt-3 text-xs text-muted">{{ __('m03.list.rules_note') }}</p>
        <a href="{{ route('visits.index', array_filter(['tab' => 'availability', 'branch' => $filters['branch'] ?? null])) }}" class="sf-btn sf-btn-secondary sf-btn-sm mt-4">{{ __('m03.list.open_availability') }}</a>
    </section>

    <section class="sf-card p-5">
        <h2 class="text-base font-bold font-display">{{ __('m03.list.impact_title') }}</h2>
        <dl class="mt-3 divide-y divide-line text-sm">
            @foreach ($pathImpact as $key => $n)
                <div class="flex items-center justify-between py-2"><dt class="text-muted">{{ __('m03.list.impact.' . $key) }}</dt><dd class="font-semibold">{{ Number::format($n) }}</dd></div>
            @endforeach
        </dl>
        <p class="mt-3 text-xs text-muted">{{ __('m03.list.impact_note') }}</p>
    </section>
</div>

@include('visits._action_dialogs')
