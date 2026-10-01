@php
$moduleData = \App\Support\ModuleCatalog::find('M10');
$moduleName = __('messages.module.M10');
@endphp

<x-app-layout
    :active="'M10'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.subscription.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M10</span></span>
                <span class="hidden md:inline text-[11px] text-muted">{{ $moduleData['screens'] }} {{ __('messages.module.code') }}</span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-stat-card :label="__('messages.subscription.kpi_plans')" :value="Number::format($totals['plans'])" icon="grid" :hint="__('messages.subscription.plans_hint')" />
            <x-stat-card :label="__('messages.subscription.kpi_status')" :value="__('messages.subscription.statuses.' . ($subscription?->status ?? 'expired'))" icon="card" :hint="__('messages.subscription.renews_at_label') . ': ' . optional($subscription?->renews_at)->format('Y-m-d')" />
            <x-stat-card :label="__('messages.subscription.kpi_pending')" :value="Number::format($totals['invoices_pending'])" icon="document" :hint="__('messages.subscription.kpi_invoices') . ': ' . Number::format($totals['invoices_total'])" />
            <x-stat-card :label="__('messages.subscription.kpi_methods')" :value="Number::format($totals['methods'])" icon="card" :hint="__('messages.subscription.payments_hint')" />
        </div>

        <x-tabs
            :items="[
                ['key' => 'plans', 'label' => __('messages.subscription.tabs.plans'), 'count' => $totals['plans'], 'url' => route('subscription.index', ['tab' => 'plans'])],
                ['key' => 'limits', 'label' => __('messages.subscription.tabs.limits'), 'count' => $totals['limits'], 'url' => route('subscription.index', ['tab' => 'limits'])],
                ['key' => 'subscribe', 'label' => __('messages.subscription.tabs.subscribe'), 'count' => $subscription ? 1 : 0, 'url' => route('subscription.index', ['tab' => 'subscribe'])],
                ['key' => 'invoices', 'label' => __('messages.subscription.tabs.invoices'), 'count' => $invoices->count(), 'url' => route('subscription.index', ['tab' => 'invoices'])],
                ['key' => 'payments', 'label' => __('messages.subscription.tabs.payments'), 'count' => $totals['methods'], 'url' => route('subscription.index', ['tab' => 'payments'])],
            ]"
            :active="$tab"
        />

        @include('subscription.tabs.' . $tab)
    </div>
</x-app-layout>