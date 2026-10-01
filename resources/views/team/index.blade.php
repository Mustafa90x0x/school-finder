@php
$moduleData = \App\Support\ModuleCatalog::find('M09');
$moduleName = __('messages.module.M09');
@endphp

<x-app-layout
    :active="'M09'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.team.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M09</span></span>
                <span class="hidden md:inline text-[11px] text-muted">{{ $moduleData['screens'] }} {{ __('messages.module.code') }}</span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-stat-card :label="__('messages.team.kpi_members')" :value="Number::format($totals['members_active']) . '/' . Number::format($totals['members'])" icon="user-circle" :hint="__('messages.team.kpi_members_hint')" />
            <x-stat-card :label="__('messages.team.kpi_active')" :value="Number::format($totals['members_active'])" icon="spark" :hint="__('messages.team.kpi_active_hint')" />
            <x-stat-card :label="__('messages.team.kpi_roles')" :value="Number::format($totals['roles'])" icon="shield" :hint="__('messages.team.kpi_roles_hint')" />
            <x-stat-card :label="__('messages.team.kpi_scope')" :value="Number::format($totals['assignments'])" icon="grid" :hint="__('messages.team.kpi_scope_hint')" />
        </div>

        <x-tabs
            :items="[
                ['key' => 'members', 'label' => __('messages.team.tabs.members'), 'count' => $totals['members'], 'url' => route('team.index', ['tab' => 'members'])],
                ['key' => 'roles', 'label' => __('messages.team.tabs.roles'), 'count' => $totals['roles'], 'url' => route('team.index', ['tab' => 'roles'])],
                ['key' => 'scope', 'label' => __('messages.team.tabs.scope'), 'count' => $totals['assignments'], 'url' => route('team.index', ['tab' => 'scope'])],
                ['key' => 'audit', 'label' => __('messages.team.tabs.audit'), 'count' => $totals['audit'], 'url' => route('team.index', ['tab' => 'audit'])],
            ]"
            :active="$tab"
        />

        @include('team.tabs.' . $tab)
    </div>
</x-app-layout>