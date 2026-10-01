@php
$moduleData = \App\Support\ModuleCatalog::find('M02');
$moduleName = __('messages.module.M02');
@endphp

<x-app-layout
    :active="'M02'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.leads.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M02</span></span>
                <span class="hidden md:inline text-[11px] text-muted">{{ $moduleData['screens'] }} {{ __('messages.module.code') }}</span>
                <button
                    type="button"
                    class="sf-btn sf-btn-primary sf-btn-sm"
                    x-data
                    @click="$dispatch('sf-open-add-lead')"
                >
                    <x-icon name="user-plus" class="w-4 h-4" />
                    {{ __('messages.leads.add') }}
                </button>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        {{-- مؤشرات KPI — ضمن نطاق وصول المستخدم --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-stat-card :label="__('messages.leads.kpi_total')" :value="Number::format($counts['all'])" icon="users" :hint="__('messages.leads.kpi_hint')" />
            <x-stat-card :label="__('messages.leads.kpi_new_week')" :value="Number::format($counts['week'])" icon="user-plus" :hint="__('messages.leads.kpi_hint')" />
            <x-stat-card :label="__('messages.leads.kpi_followups')" :value="Number::format($counts['followups'])" icon="clock" :hint="__('messages.leads.kpi_hint')" />
            <x-stat-card :label="__('messages.leads.kpi_enrolled')" :value="Number::format($counts['enrolled'])" icon="check-badge" :hint="__('messages.leads.kpi_hint')" />
        </div>

        {{-- تبويبات الموديول — تُنقل بين شاشات M02 --}}
        <x-tabs
            :items="[
                ['key' => 'all',        'label' => __('messages.leads.tabs.all'), 'count' => $counts['all'], 'url' => route('leads.index', ['tab' => 'all'])],
                ['key' => 'inquiries',  'label' => __('messages.leads.tabs.inquiries'), 'count' => $counts['inquiries'], 'url' => route('leads.index', ['tab' => 'inquiries'])],
                ['key' => 'followups',  'label' => __('messages.leads.tabs.followups'), 'count' => $counts['followups'], 'url' => route('leads.index', ['tab' => 'followups'])],
                ['key' => 'stages',     'label' => __('messages.leads.tabs.stages'), 'url' => route('leads.index', ['tab' => 'stages'])],
                ['key' => 'campaigns',  'label' => __('messages.leads.tabs.campaigns'), 'url' => route('leads.index', ['tab' => 'campaigns'])],
                ['key' => 'tasks',      'label' => __('messages.leads.tabs.tasks'), 'url' => route('leads.index', ['tab' => 'tasks'])],
            ]"
            :active="$tab"
        />

        {{-- أشرطة التصفية --}}
        <x-card :title="__('messages.leads.filters_title')">
            <form method="GET" action="{{ route('leads.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="{{ $tab }}">

                <div class="sf-search min-w-[12rem] flex-1">
                    <x-icon name="search" class="w-4 h-4 text-muted" />
                    <input
                        type="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="{{ __('messages.leads.search_placeholder') }}"
                        aria-label="{{ __('messages.common.search') }}"
                    />
                </div>

                <div class="flex flex-wrap items-end gap-3">
                    <label class="flex flex-col gap-1 text-[11px] text-muted">
                        {{ __('messages.leads.filter_branch') }}
                        <select name="branch" class="sf-input w-40">
                            <option value="">{{ __('messages.leads.filter_all') }}</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string) $filterBranch === (string) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="flex flex-col gap-1 text-[11px] text-muted">
                        {{ __('messages.leads.filter_stage') }}
                        <select name="status" class="sf-input w-40">
                            <option value="">{{ __('messages.leads.filter_all') }}</option>
                            @foreach ($statuses as $s)
                                <option value="{{ $s['key'] }}" @selected($filterStatus === $s['key'])>{{ $s['label'] }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="flex flex-col gap-1 text-[11px] text-muted">
                        {{ __('messages.leads.filter_year') }}
                        <select name="year" class="sf-input w-40">
                            <option value="">{{ __('messages.leads.filter_all') }}</option>
                            @foreach ($years as $year)
                                <option value="{{ $year->id }}" @selected((string) $filterYear === (string) $year->id)>{{ $year->name }}</option>
                            @endforeach
                        </select>
                    </label>

                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.filter') }}</button>

                    @if ($hasFilters)
                        <a href="{{ route('leads.index', ['tab' => $tab]) }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                            <x-icon name="x" class="w-4 h-4" />
                            {{ __('messages.common.clear_filters') }}
                        </a>
                    @endif
                </div>
            </form>
        </x-card>

        {{-- محتوى التبويبات --}}
        @if ($tab === 'all' || $tab === 'followups')
            <x-card>
                @if ($leads->isEmpty())
                    @if ($hasFilters)
                        <x-state-filtered-empty
                            icon="filter"
                        >
                            <x-slot name="actions">
                                <a href="{{ route('leads.index', ['tab' => $tab]) }}" class="sf-btn sf-btn-primary sf-btn-sm">
                                    {{ __('messages.common.clear_filters') }}
                                </a>
                            </x-slot>
                        </x-state-filtered-empty>
                    @else
                        <x-state-empty
                            icon="users"
                            :title="__('messages.leads.empty_title')"
                            :hint="__('messages.leads.empty_hint')"
                        >
                            <x-slot name="actions">
                                <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-open-add-lead')">
                                    <x-icon name="user-plus" class="w-4 h-4" />
                                    {{ __('messages.leads.add') }}
                                </button>
                            </x-slot>
                        </x-state-empty>
                    @endif
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.leads.col_lead') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.leads.col_stage') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.leads.col_branch') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.leads.col_channel') }}</th>
                                    <th class="text-right">{{ __('messages.leads.col_status') }}</th>
                                    <th class="text-right hidden sm:table-cell">{{ __('messages.leads.col_last') }}</th>
                                    <th class="text-right">{{ __('messages.leads.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($leads as $lead)
                                    <tr>
                                        <td>
                                            <a href="{{ route('leads.show', $lead) }}" class="font-semibold text-primary-700 hover:text-primary-600">
                                                {{ $lead->full_name }}
                                            </a>
                                            <div class="bidi-ltr text-[11px] text-muted">{{ $lead->phone }}</div>
                                            @if ($lead->inquiries_count > 0)
                                                <div class="text-[10px] text-muted">{{ $lead->inquiries_count }} {{ __('messages.leads.count_plural') }}</div>
                                            @endif
                                        </td>
                                        <td class="hidden lg:table-cell">
                                            <div class="text-xs text-ink">{{ $lead->grade }}</div>
                                            <div class="text-[11px] text-muted bidi-ltr">{{ $lead->academicYear?->code }}</div>
                                        </td>
                                        <td class="hidden md:table-cell text-xs text-muted">{{ $lead->branch?->name }}</td>
                                        <td class="hidden lg:table-cell">
                                            <span class="sf-badge badge-gray">{{ __('messages.leads.channels.' . $lead->source) }}</span>
                                        </td>
                                        <td>
                                            <span class="sf-badge badge-{{ $lead->stage_color }}">
                                                <span class="sf-dot"></span>
                                                {{ $lead->stage_label }}
                                            </span>
                                        </td>
                                        <td class="hidden sm:table-cell text-xs text-muted bidi-ltr">
                                            {{ $lead->last_activity_at?->diffForHumans() ?? '—' }}
                                        </td>
                                        <td>
                                            <a href="{{ route('leads.show', $lead) }}" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.leads.open_profile') }}">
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
                        {{ $leads->links() }}
                    </div>
                @endif
            </x-card>

        @elseif ($tab === 'inquiries')
            <x-card :title="__('messages.leads.inquiries_title')">
                @if ($recentInquiries?->isEmpty())
                    <x-state-empty
                        icon="inbox"
                        :title="__('messages.leads.no_data_title')"
                        :hint="__('messages.leads.no_data_hint')"
                    />
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($recentInquiries as $inquiry)
                            <li class="flex items-start gap-3 py-3.5">
                                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full {{ $inquiry->direction === 'out' ? 'bg-primary-50 text-primary-700' : 'bg-blue-50 text-blue-700' }}">
                                    <x-icon :name="$inquiry->direction === 'out' ? 'send' : 'inbox'" class="w-4 h-4" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <a href="{{ route('leads.show', ['opportunity' => $inquiry->opportunity, 'tab' => 'inquiries']) }}" class="text-xs font-semibold text-ink hover:text-primary-700">
                                            {{ $inquiry->opportunity?->full_name }}
                                        </a>
                                        <span class="text-[10px] text-muted bidi-ltr">{{ $inquiry->sent_at?->diffForHumans() }}</span>
                                    </div>
                                    <p class="mt-1 text-xs text-muted line-clamp-2">{{ $inquiry->content }}</p>
                                </div>
                                <div class="shrink-0 text-left">
                                    <span class="sf-badge badge-gray">{{ $inquiry->channel_label }}</span>
                                    <span class="mt-1.5 block sf-badge {{ $inquiry->status === 'failed' ? 'badge-red' : ($inquiry->status === 'read' ? 'badge-green' : 'badge-blue') }}">
                                        {{ $inquiry->status_label }}
                                    </span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

        @elseif ($tab === 'stages')
            <div class="flex gap-4 overflow-x-auto pb-2" role="list" aria-label="{{ __('messages.leads.tabs.stages') }}">
                @foreach ($board as $column)
                    <div class="w-72 shrink-0 sf-card p-3">
                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center gap-2">
                                <span class="sf-dot" style="background-color: var(--color-{{ $column['stage_color'] ?? 'gray' }}-500)"></span>
                                <span class="text-xs font-semibold">{{ $column['label'] }}</span>
                            </div>
                            <span class="text-[11px] font-semibold sf-badge badge-gray bidi-ltr">{{ $column['count'] }}</span>
                        </div>
                        <div class="space-y-2">
                            @if ($column['items']->isEmpty())
                                <div class="rounded-lg border border-dashed border-line py-4 text-center text-[11px] text-muted">
                                    {{ __('messages.leads.no_data_title') }}
                                </div>
                            @else
                                @foreach ($column['items'] as $item)
                                    <a href="{{ route('leads.show', $item) }}" class="block rounded-lg border border-line bg-background hover:border-primary-200 px-3 py-2.5">
                                        <div class="text-xs font-semibold text-ink">{{ $item->full_name }}</div>
                                        <div class="mt-0.5 flex justify-between text-[10px] text-muted">
                                            <span class="bidi-ltr">{{ $item->phone }}</span>
                                            <span>{{ $item->branch?->name }}</span>
                                        </div>
                                    </a>
                                @endforeach
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

        @else
            <x-card>
                <x-state-empty
                    icon="kanban"
                    :title="__('messages.leads.no_data_title')"
                    :hint="__('messages.leads.no_data_hint')"
                />
            </x-card>
        @endif

    </div>

    {{-- إضافة عميل — حوار --}}
    <div x-data="{ open: false }" x-on:sf-open-add-lead.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.leads.new_lead_modal') }}">
                <form method="POST" action="{{ route('leads.store') }}" class="p-5">
                    @csrf

                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-sm font-semibold font-display">{{ __('messages.leads.new_lead_modal') }}</h2>
                            <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.leads.new_lead_hint') }}</p>
                        </div>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="col-span-1 sm:col-span-2">
                            <x-input-label for="lf">{{ __('messages.leads.field_first_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input id="lf" name="first_name" class="mt-1 w-full" value="{{ old('first_name') }}" required />
                            <x-input-error :messages="$errors->get('first_name')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="ll">{{ __('messages.leads.field_last_name') }}</x-input-label>
                            <x-text-input id="ll" name="last_name" class="mt-1 w-full" value="{{ old('last_name') }}" />
                            <x-input-error :messages="$errors->get('last_name')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lp">{{ __('messages.leads.field_phone') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input id="lp" name="phone" class="mt-1 w-full bidi-ltr text-right" value="{{ old('phone') }}" required placeholder="05xxxxxxxx" />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lg">{{ __('messages.leads.field_guardian') }}</x-input-label>
                            <x-text-input id="lg" name="guardian_name" class="mt-1 w-full" value="{{ old('guardian_name') }}" />
                            <x-input-error :messages="$errors->get('guardian_name')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lgr">{{ __('messages.leads.field_guardian_relation') }}</x-input-label>
                            <x-text-input id="lgr" name="guardian_relation" class="mt-1 w-full" value="{{ old('guardian_relation') }}" />
                            <x-input-error :messages="$errors->get('guardian_relation')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lb">{{ __('messages.leads.filter_branch') }} <span class="text-red-500">*</span></x-input-label>
                            <select id="lb" name="branch_id" class="sf-input mt-1 w-full" required>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected((string) old('branch_id') === (string) $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('branch_id')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="ly">{{ __('messages.leads.filter_year') }} <span class="text-red-500">*</span></x-input-label>
                            <select id="ly" name="academic_year_id" class="sf-input mt-1 w-full" required>
                                @foreach ($years as $year)
                                    <option value="{{ $year->id }}" @selected($year->is_current)>{{ $year->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('academic_year_id')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="ls">{{ __('messages.leads.field_stage') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input id="ls" name="grade" class="mt-1 w-full" value="{{ old('grade') }}" required />
                            <x-input-error :messages="$errors->get('grade')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lc">{{ __('messages.leads.field_channel') }}</x-input-label>
                            <select id="lc" name="source" class="sf-input mt-1 w-full">
                                @foreach (config('schoolfinder.opportunity.channels') as $channel)
                                    <option value="{{ $channel }}" @selected(old('source', 'other') === $channel)>{{ __('messages.leads.channels.' . $channel) }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('source')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="le">{{ __('messages.leads.field_email') }}</x-input-label>
                            <x-text-input id="le" name="email" type="email" class="mt-1 w-full" value="{{ old('email') }}" />
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lbd">{{ __('messages.leads.field_birth_date') }}</x-input-label>
                            <x-text-input id="lbd" name="birth_date" type="date" class="mt-1 w-full" value="{{ old('birth_date') }}" />
                            <x-input-error :messages="$errors->get('birth_date')" class="mt-1" />
                        </div>

                        <div class="col-span-1 sm:col-span-2">
                            <x-input-label for="ln">{{ __('messages.leads.field_notes') }}</x-input-label>
                            <textarea id="ln" name="notes" rows="3" class="sf-input mt-1 w-full">{{ old('notes') }}</textarea>
                            <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            <x-icon name="check" class="w-4 h-4" />
                            {{ __('messages.leads.add') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>