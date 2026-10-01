@php
$moduleData = \App\Support\ModuleCatalog::find('M03');
$moduleName = __('messages.module.M03');
@endphp

<x-app-layout
    :active="'M03'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.visits.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M03</span></span>
                <span class="hidden md:inline text-[11px] text-muted">{{ $moduleData['screens'] }} {{ __('messages.module.code') }}</span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        @php
        $kpi = [
            ['label' => __('messages.visits.kpi_today'), 'value' => $counts['today'], 'icon' => 'calendar'],
            ['label' => __('messages.visits.kpi_upcoming'), 'value' => $counts['upcoming'], 'icon' => 'clock'],
            ['label' => __('messages.visits.kpi_past'), 'value' => $counts['past'], 'icon' => 'check'],
            ['label' => __('messages.visits.kpi_cancelled'), 'value' => $counts['cancelled'], 'icon' => 'ticket'],
        ];
        @endphp

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            @foreach ($kpi as $k)
                <x-stat-card :label="$k['label']" :value="Number::format($k['value'])" :icon="$k['icon']" :hint="__('messages.visits.kpi_hint')" />
            @endforeach
        </div>

        <x-tabs
            :items="[
                ['key' => 'today',     'label' => __('messages.visits.tabs.today'), 'count' => $counts['today'], 'url' => route('visits.index', ['tab' => 'today'])],
                ['key' => 'upcoming',  'label' => __('messages.visits.tabs.upcoming'), 'count' => $counts['upcoming'], 'url' => route('visits.index', ['tab' => 'upcoming'])],
                ['key' => 'past',      'label' => __('messages.visits.tabs.past'), 'count' => $counts['past'], 'url' => route('visits.index', ['tab' => 'past'])],
                ['key' => 'cancelled', 'label' => __('messages.visits.tabs.cancelled'), 'count' => $counts['cancelled'], 'url' => route('visits.index', ['tab' => 'cancelled'])],
            ]"
            :active="$tab"
        />

        <x-card :title="__('messages.leads.filters_title')">
            <form method="GET" action="{{ route('visits.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="{{ $tab }}">

                <div class="sf-search min-w-[12rem] flex-1">
                    <x-icon name="search" class="w-4 h-4 text-muted" />
                    <input
                        type="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="{{ __('messages.visits.search_placeholder') }}"
                        aria-label="{{ __('messages.common.search') }}"
                    />
                </div>

                <label class="flex flex-col gap-1 text-[11px] text-muted">
                    {{ __('messages.visits.filter_branch') }}
                    <select name="branch" class="sf-input w-40">
                        <option value="">{{ __('messages.visits.filter_all') }}</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) $filterBranch === (string) $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </label>

                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.filter') }}</button>

                @if ($hasFilters)
                    <a href="{{ route('visits.index', ['tab' => $tab]) }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                        <x-icon name="x" class="w-4 h-4" />
                        {{ __('messages.common.clear_filters') }}
                    </a>
                @endif
            </form>
        </x-card>

        <x-card>
            @if ($visits->isEmpty())
                @if ($hasFilters)
                    <x-state-filtered-empty icon="filter">
                        <x-slot name="actions">
                            <a href="{{ route('visits.index', ['tab' => $tab]) }}" class="sf-btn sf-btn-primary sf-btn-sm">
                                {{ __('messages.common.clear_filters') }}
                            </a>
                        </x-slot>
                    </x-state-filtered-empty>
                @else
                    <x-state-empty
                        icon="visit"
                        :hint="$tab === 'cancelled'
                            ? __('messages.visits.empty_cancelled')
                            : __('messages.visits.empty_today')"
                    />
                @endif
            @else
                <div class="overflow-x-auto">
                    <table class="sf-table w-full text-sm">
                        <thead>
                            <tr>
                                <th class="text-right">{{ __('messages.visits.col_lead') }}</th>
                                <th class="text-right">{{ __('messages.visits.col_time') }}</th>
                                <th class="text-right hidden lg:table-cell">{{ __('messages.visits.col_duration') }}</th>
                                <th class="text-right hidden md:table-cell">{{ __('messages.visits.col_location') }}</th>
                                <th class="text-right hidden lg:table-cell">{{ __('messages.visits.col_responsible') }}</th>
                                <th class="text-right">{{ __('messages.visits.col_status') }}</th>
                                <th class="text-right hidden sm:table-cell">{{ __('messages.visits.col_result') }}</th>
                                <th class="text-right">{{ __('messages.leads.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($visits as $visit)
                                <tr>
                                    <td>
                                        <a href="{{ route('leads.show', ['opportunity' => $visit->opportunity_id, 'tab' => 'visits']) }}" class="font-semibold text-primary-700 hover:text-primary-600">
                                            {{ $visit->opportunity?->full_name }}
                                        </a>
                                        <div class="bidi-ltr text-[11px] text-muted">{{ $visit->opportunity?->phone }}</div>
                                    </td>
                                    <td class="text-xs text-ink bidi-ltr">
                                        {{ optional($visit->scheduled_at)->format('Y-m-d H:i') }}
                                    </td>
                                    <td class="hidden lg:table-cell text-xs text-muted">
                                        {{ $visit->duration_minutes }} {{ __('messages.visits.unit_minutes') }}
                                    </td>
                                    <td class="hidden md:table-cell text-xs text-muted">{{ $visit->location ?: '—' }}</td>
                                    <td class="hidden lg:table-cell text-xs text-muted">{{ $visit->responsible?->name ?: '—' }}</td>
                                    <td>
                                        <span class="sf-badge badge-{{ $visit->status_color }}">
                                            <span class="sf-dot"></span>
                                            {{ $visit->status_label }}
                                        </span>
                                    </td>
                                    <td class="hidden sm:table-cell text-xs text-muted">
                                        @if ($visit->status === 'completed')
                                            {{ \App\Services\VisitService::resultLabel($visit->result) }}
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($visit->status === 'scheduled')
                                            <div class="flex items-center gap-1">
                                                <form method="POST" action="{{ route('visits.complete', $visit) }}" class="inline">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="result" value="attended">
                                                    <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm text-green-700" title="{{ __('messages.visits.mark_complete') }}">
                                                        <x-icon name="check" class="w-4 h-4" />
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('visits.cancel', $visit) }}" class="inline">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm text-red-500" title="{{ __('messages.visits.cancel_visit') }}">
                                                        <x-icon name="x" class="w-4 h-4" />
                                                    </button>
                                                </form>
                                            </div>
                                        @else
                                            <a href="{{ route('leads.show', ['opportunity' => $visit->opportunity_id, 'tab' => 'visits']) }}" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.common.view') }}">
                                                <x-icon name="eye" class="w-4 h-4" />
                                                <span class="hidden sm:inline">{{ __('messages.common.view') }}</span>
                                            </a>
                                        @endif
                                        @if ($visit->cancel_reason && $visit->status === 'cancelled')
                                            <div class="text-[10px] text-red-500 mt-1">{{ $visit->cancel_reason }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-line px-4 py-3">
                    {{ $visits->links() }}
                </div>
            @endif
        </x-card>

    </div>
</x-app-layout>