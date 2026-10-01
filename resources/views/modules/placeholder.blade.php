@php
$moduleData = \App\Support\ModuleCatalog::find($module ?? '');
$moduleName = $moduleData ? __('messages.module.' . $module) : __('messages.module.code');
$screens = $moduleData['screens'] ?? 0;
@endphp

<x-app-layout
    :active="$module"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-page-header
        :title="$moduleName"
        :subtitle="__('messages.module_placeholder.hint')"
    />

    <div class="p-4 lg:p-8 space-y-6">

        <x-card :title="$moduleName">
            <x-slot name="actions">
                <span class="sf-badge badge-gray">{{ $screens }}</span>
                <span class="hidden sm:inline text-[11px] text-muted">{{ __('messages.module_placeholder.screens_count') }}</span>
                <span class="sf-badge badge-amber">{{ $module }}</span>
            </x-slot>

            <x-state-empty
                icon="spark"
                :hint="__('messages.module_placeholder.empty_hint')"
            >
                <x-slot name="actions">
                    <a href="{{ route('dashboard') }}" class="sf-btn sf-btn-primary sf-btn-sm">
                        {{ __('messages.breadcrumb.dashboard') }}
                    </a>
                </x-slot>
            </x-state-empty>
        </x-card>

        <div class="flex flex-wrap items-center gap-2" role="status" aria-live="polite">
            <x-badge color="teal" dot><span class="bidi-ltr">Phase 1 · Foundation</span></x-badge>
            <x-badge color="blue" dot><span class="bidi-ltr">Laravel 12 + Livewire 4</span></x-badge>
            <x-badge color="green" dot>{{ __('messages.module.desktop_only') }}</x-badge>
        </div>

    </div>
</x-app-layout>