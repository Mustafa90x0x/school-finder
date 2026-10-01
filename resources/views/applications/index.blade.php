@php
$moduleData = \App\Support\ModuleCatalog::find('M04');
$moduleName = __('messages.module.M04');
@endphp

<x-app-layout
    :active="'M04'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.applications.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M04</span></span>
                <span class="hidden md:inline text-[11px] text-muted">{{ $moduleData['screens'] }} {{ __('messages.module.code') }}</span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        @php
        $kpi = [
            ['label' => __('messages.applications.kpi_all'), 'value' => $counts['all'], 'icon' => 'document'],
            ['label' => __('messages.applications.kpi_active'), 'value' => $counts['active'], 'icon' => 'activity'],
            ['label' => __('messages.applications.kpi_pending_docs'), 'value' => $counts['pending_docs'], 'icon' => 'document-text'],
            ['label' => __('messages.applications.kpi_decisions'), 'value' => $counts['decisions'], 'icon' => 'check-badge'],
        ];
        @endphp

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            @foreach ($kpi as $k)
                <x-stat-card :label="$k['label']" :value="Number::format($k['value'])" :icon="$k['icon']" :hint="__('messages.applications.kpi_hint')" />
            @endforeach
        </div>

        <x-tabs
            :items="[
                ['key' => 'all',        'label' => __('messages.applications.tabs.all'), 'count' => $counts['all'], 'url' => route('applications.index', ['tab' => 'all'])],
                ['key' => 'active',     'label' => __('messages.applications.tabs.active'), 'count' => $counts['active'], 'url' => route('applications.index', ['tab' => 'active'])],
                ['key' => 'documents',  'label' => __('messages.applications.tabs.documents'), 'count' => $counts['documents'], 'url' => route('applications.index', ['tab' => 'documents'])],
                ['key' => 'interviews', 'label' => __('messages.applications.tabs.interviews'), 'count' => $counts['interviews'], 'url' => route('applications.index', ['tab' => 'interviews'])],
                ['key' => 'decisions',  'label' => __('messages.applications.tabs.decisions'), 'count' => $counts['decisions'], 'url' => route('applications.index', ['tab' => 'decisions'])],
                ['key' => 'enrolled',   'label' => __('messages.applications.tabs.enrolled'), 'count' => $counts['enrolled'], 'url' => route('applications.index', ['tab' => 'enrolled'])],
            ]"
            :active="$activeTab"
        />

        <x-card :title="__('messages.applications.filters_title')">
            <form method="GET" action="{{ route('applications.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="{{ $activeTab }}">

                <div class="sf-search min-w-[12rem] flex-1">
                    <x-icon name="search" class="w-4 h-4 text-muted" />
                    <input
                        type="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="{{ __('messages.applications.search_placeholder') }}"
                        aria-label="{{ __('messages.common.search') }}"
                    />
                </div>

                <div class="flex flex-wrap items-end gap-3">
                    <label class="flex flex-col gap-1 text-[11px] text-muted">
                        {{ __('messages.applications.filter_branch') }}
                        <select name="branch" class="sf-input w-40">
                            <option value="">{{ __('messages.leads.filter_all') }}</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string) $filterBranch === (string) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="flex flex-col gap-1 text-[11px] text-muted">
                        {{ __('messages.applications.filter_status') }}
                        <select name="status" class="sf-input w-40">
                            <option value="">{{ __('messages.leads.filter_all') }}</option>
                            @foreach ($statuses as $s)
                                <option value="{{ $s['key'] }}" @selected($filterStatus === $s['key'])>{{ $s['label'] }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="flex flex-col gap-1 text-[11px] text-muted">
                        {{ __('messages.applications.filter_year') }}
                        <select name="year" class="sf-input w-40">
                            <option value="">{{ __('messages.leads.filter_all') }}</option>
                            @foreach ($years as $year)
                                <option value="{{ $year->id }}" @selected((string) $filterYear === (string) $year->id)>{{ $year->name }}</option>
                            @endforeach
                        </select>
                    </label>

                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.filter') }}</button>

                    @if ($hasFilters)
                        <a href="{{ route('applications.index', ['tab' => $activeTab]) }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                            <x-icon name="x" class="w-4 h-4" />
                            {{ __('messages.common.clear_filters') }}
                        </a>
                    @endif
                </div>
            </form>
        </x-card>

        <x-card>
            @if ($applications->isEmpty())
                @if ($hasFilters)
                    <x-state-filtered-empty icon="filter">
                        <x-slot name="actions">
                            <a href="{{ route('applications.index', ['tab' => $activeTab]) }}" class="sf-btn sf-btn-primary sf-btn-sm">
                                {{ __('messages.common.clear_filters') }}
                            </a>
                        </x-slot>
                    </x-state-filtered-empty>
                @else
                    <x-state-empty
                        icon="document"
                        :title="__('messages.applications.empty_title')"
                        :hint="__('messages.applications.empty_hint')"
                    />
                @endif
            @else
                <div class="overflow-x-auto">
                    <table class="sf-table w-full text-sm">
                        <thead>
                            <tr>
                                <th class="text-right">{{ __('messages.applications.col_applicant') }}</th>
                                <th class="text-right hidden lg:table-cell">{{ __('messages.applications.col_guardian') }}</th>
                                <th class="text-right hidden md:table-cell">{{ __('messages.applications.col_branch') }}</th>
                                <th class="text-right hidden lg:table-cell">{{ __('messages.applications.field_grade') }}</th>
                                <th class="text-right hidden sm:table-cell">{{ __('messages.applications.col_docs') }}</th>
                                <th class="text-right">{{ __('messages.applications.col_status') }}</th>
                                <th class="text-right hidden lg:table-cell">{{ __('messages.applications.col_decision') }}</th>
                                <th class="text-right hidden sm:table-cell">{{ __('messages.applications.col_last') }}</th>
                                <th class="text-right">{{ __('messages.leads.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($applications as $application)
                                <tr>
                                    <td>
                                        <a href="{{ route('applications.show', $application) }}" class="font-semibold text-primary-700 hover:text-primary-600">
                                            {{ $application->full_name }}
                                        </a>
                                        <div class="bidi-ltr text-[11px] text-muted">{{ $application->phone }}</div>
                                        <div class="text-[10px] text-muted">{{ $application->academicYear?->name }}</div>
                                    </td>
                                    <td class="hidden lg:table-cell text-xs text-muted">
                                        <div>{{ $application->guardian_name }}</div>
                                    </td>
                                    <td class="hidden md:table-cell text-xs text-muted">{{ $application->branch?->name }}</td>
                                    <td class="hidden lg:table-cell text-xs text-ink">{{ $application->grade }}</td>
                                    <td class="hidden sm:table-cell">
                                        @if ($application->documents_count > 0)
                                            <span class="sf-badge badge-amber">{{ $application->documents_count }}</span>
                                        @else
                                            <span class="text-xs text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="sf-badge badge-{{ $application->status_color }}">
                                            <span class="sf-dot"></span>
                                            {{ $application->status_label }}
                                        </span>
                                    </td>
                                    <td class="hidden lg:table-cell">
                                        @if ($application->decision_type)
                                            <span class="sf-badge {{ $application->decision_type === 'reject' ? 'badge-red' : ($application->decision_type === 'waitlist' ? 'badge-amber' : 'badge-green') }}">
                                                {{ \App\Services\ApplicationService::decisionLabel($application->decision_type) }}
                                            </span>
                                        @else
                                            <span class="text-xs text-muted">{{ __('messages.applications.no_decision') }}</span>
                                        @endif
                                    </td>
                                    <td class="hidden sm:table-cell text-xs text-muted bidi-ltr">
                                        {{ $application->last_activity_at?->diffForHumans() ?? '—' }}
                                    </td>
                                    <td>
                                        <a href="{{ route('applications.show', $application) }}" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.applications.open_profile') }}">
                                            <x-icon name="eye" class="w-4 h-4" />
                                            <span class="hidden sm:inline">{{ __('messages.common.view') }}</span>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-line px-4 py-3">
                    {{ $applications->links() }}
                </div>
            @endif
        </x-card>

    </div>
</x-app-layout>