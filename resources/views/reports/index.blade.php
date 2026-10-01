@php
$moduleName = __('messages.module.M08');
@endphp

<x-app-layout
    :active="'M08'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.reports.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M08</span></span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <x-tabs
            :items="array_map(fn ($key) => [
                'key' => $key,
                'label' => __('messages.reports.tabs.' . $key),
                'url' => route('reports.index', ['tab' => $key]),
            ], $tabs)"
            :active="$tab"
        />

        @include('reports.tabs.' . $tab)
    </div>
</x-app-layout>