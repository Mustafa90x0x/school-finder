@php
$moduleData = \App\Support\ModuleCatalog::find('M07');
$moduleName = __('messages.module.M07');
@endphp

<x-app-layout
    :active="'M07'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.campaigns.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M07</span></span>
                <a class="sf-btn sf-btn-primary sf-btn-sm" href="{{ route('campaigns.create', ['step' => 1]) }}">
                    <x-icon name="plus" class="w-4 h-4" />
                    {{ __('messages.campaigns.tabs.create') }}
                </a>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-stat-card :label="__('messages.campaigns.kpi_total')" :value="Number::format($totals['total'])" icon="megaphone" :hint="__('messages.campaigns.kpi_total_hint')" />
            <x-stat-card :label="__('messages.campaigns.kpi_active')" :value="Number::format($totals['active'])" icon="activity" :hint="__('messages.campaigns.kpi_active_hint')" />
            <x-stat-card :label="__('messages.campaigns.kpi_attributed')" :value="Number::format($totals['attributed'])" icon="users" :hint="__('messages.campaigns.kpi_attributed_hint')" />
            <x-stat-card :label="__('messages.campaigns.kpi_goal')" :value="Number::format($totals['goal'])" icon="target" :hint="__('messages.campaigns.kpi_goal_hint')" />
        </div>

        <x-tabs
            :items="[
                ['key' => 'campaigns', 'label' => __('messages.campaigns.tabs.campaigns'), 'count' => $totals['total'], 'url' => route('campaigns.index')],
                ['key' => 'create', 'label' => __('messages.campaigns.tabs.create'), 'url' => route('campaigns.create', ['step' => 1])],
            ]"
            :active="'campaigns'"
        />

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('campaigns.index') }}"
               class="text-xs px-3 py-1.5 rounded-full border transition-colors {{ ! $hasFilters ? 'bg-ink text-white border-ink' : 'border-[#E3DFD6] text-muted hover:text-ink' }}">
                {{ __('messages.campaigns.filter_all') }}
            </a>
            @foreach ($statuses as $key => $cfg)
                <a href="{{ route('campaigns.index', ['status' => $key]) }}"
                   class="text-xs px-3 py-1.5 rounded-full border transition-colors {{ $filter === $key ? 'bg-ink text-white border-ink' : 'border-[#E3DFD6] text-muted hover:text-ink' }}">
                    <span class="inline-block w-2 h-2 rounded-full mr-1" style="background-color: var(--color-{{ $cfg['color'] }}-500);"></span>
                    {{ __('messages.campaigns.statuses.' . $key) }}
                </a>
            @endforeach
        </div>

        @if ($campaigns->isEmpty())
            <x-card>
                @if ($hasFilters)
                    <x-state-filtered-empty>
                        <x-slot name="actions">
                            <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('campaigns.index') }}">{{ __('messages.common.clear_filters') }}</a>
                        </x-slot>
                    </x-state-filtered-empty>
                @else
                    <x-state-empty :title="__('messages.campaigns.list_empty')" :hint="__('messages.campaigns.list_empty')" icon="megaphone">
                        <x-slot name="actions">
                            <a class="sf-btn sf-btn-primary sf-btn-sm" href="{{ route('campaigns.create', ['step' => 1]) }}">
                                <x-icon name="plus" class="w-4 h-4" />
                                {{ __('messages.campaigns.list_empty_cta') }}
                            </a>
                        </x-slot>
                    </x-state-empty>
                @endif
            </x-card>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                @foreach ($campaigns as $campaign)
                    <article class="sf-card p-5 flex flex-col gap-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-semibold font-display text-ink truncate">{{ $campaign->name }}</div>
                                <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                                    <span class="sf-badge badge-{{ $campaign->status_color }}">{{ $campaign->status_label }}</span>
                                    <span class="sf-badge badge-teal">{{ $campaign->objective_label }}</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-1 text-xs text-muted shrink-0">
                                <x-icon name="users" class="w-3.5 h-3.5" />
                                <span class="bidi-ltr">{{ Number::format($campaign->attributed()->count()) }}</span>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($campaign->channels_labels as $channel)
                                <span class="text-[10px] px-2 py-0.5 rounded-md bg-[#F5F3EE] text-muted">{{ $channel }}</span>
                            @endforeach
                            @if (empty($campaign->channels_labels))
                                <span class="text-[10px] text-muted">—</span>
                            @endif
                        </div>

                        <div class="mt-auto pt-1 text-[11px] text-muted space-y-0.5">
                            @if ($campaign->start_at)
                                <div class="flex items-center gap-1">
                                    <x-icon name="visit" class="w-3.5 h-3.5" />
                                    <span class="bidi-ltr">{{ $campaign->start_at->format('Y-m-d') }} → {{ $campaign->end_at?->format('Y-m-d') ?? '…' }}</span>
                                </div>
                            @endif
                            <div class="flex items-center gap-1">
                                <x-icon name="card" class="w-3.5 h-3.5" />
                                @if ($campaign->budget)
                                    <span class="bidi-ltr">{{ Number::format($campaign->budget, 2) }} {{ $campaign->currency }}</span>
                                @else
                                    <span>—</span>
                                @endif
                            </div>
                        </div>

                        <div class="pt-2 border-t border-[#E3DFD6] flex items-center justify-between">
                            <a class="text-xs font-semibold text-[#0F5E5A] hover:underline inline-flex items-center gap-1"
                               href="{{ route('campaigns.show', $campaign) }}">
                                {{ __('messages.campaigns.tabs.campaigns') }}
                                <x-icon name="external" class="w-3.5 h-3.5" />
                            </a>
                            @if ($campaign->status === 'draft')
                                <div class="flex items-center gap-2">
                                    <a class="text-[11px] text-muted hover:text-ink underline"
                                       href="{{ route('campaigns.create', ['step' => 1, 'campaign' => $campaign->id]) }}">
                                        {{ __('messages.campaigns.list_empty_cta') }}
                                    </a>
                                    <form method="POST" action="{{ route('campaigns.destroy', $campaign) }}" onsubmit="return confirm('{{ __('messages.common.confirm') }}');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-[11px] text-red-600 hover:underline">{{ __('messages.common.delete') }}</button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>