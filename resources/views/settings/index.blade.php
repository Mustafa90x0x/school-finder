@php
$moduleData = \App\Support\ModuleCatalog::find('M11');
$moduleName = __('messages.module.M11');
@endphp

<x-app-layout
    :active="'M11'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.settings.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M11</span></span>
                <span class="hidden md:inline text-[11px] text-muted">{{ $moduleData['screens'] }} {{ __('messages.module.code') }}</span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-stat-card :label="__('messages.settings.kpi_groups')" :value="Number::format($totals['groups'])" icon="cog" :hint="__('messages.settings.hints.s01')" />
            <x-stat-card :label="__('messages.settings.kpi_fields')" :value="Number::format($totals['fields'])" icon="grid" :hint="__('messages.settings.kpi_changed') . ': ' . Number::format($totals['changed'])" />
            <x-stat-card :label="__('messages.settings.kpi_readiness')" :value="Number::format($totals['readiness_progress']) . '%'" icon="spark" :progress="$totals['readiness_progress']" :progress-label="__('messages.settings.readiness_done') . ': ' . Number::format($totals['readiness_done']) . '/' . Number::format($totals['readiness_total'])" />
            <x-stat-card :label="__('messages.settings.tabs.readiness')" :value="Number::format($totals['readiness_done']) . '/' . Number::format($totals['readiness_total'])" icon="document" :hint="__('messages.settings.hints.readiness')" />
        </div>

        @if (! $canManage)
            <div class="rounded-lg bg-blue-50 border border-blue-200 px-3 py-2 text-sm text-blue-700">{{ __('messages.settings.view_only_hint') }}</div>
        @endif

        @php
            $settingsTabs = [];
            foreach ($schema as $g => $_fields) {
                $settingsTabs[] = ['key' => $g, 'label' => __('messages.settings.tabs.' . $g), 'count' => $tabCounts[$g], 'url' => route('settings.index', ['tab' => $g])];
            }
            $settingsTabs[] = ['key' => 'readiness', 'label' => __('messages.settings.tabs.readiness'), 'count' => $totals['readiness_done'], 'url' => route('settings.index', ['tab' => 'readiness'])];
        @endphp

        <x-tabs
            :items="$settingsTabs"
            :active="$tab"
        />

        @if ($tab === 'readiness')
            @include('settings.tabs.readiness')
        @else
            @include('settings.tabs.form', ['group' => $tab])
        @endif
    </div>
</x-app-layout>