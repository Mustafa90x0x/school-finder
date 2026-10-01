<x-app-layout
    :active="'M01'"
    :crumbs="[['label' => __('messages.dashboard.title')]]"
>
    <x-page-header
        :title="__('messages.dashboard.title')"
        :subtitle="__('messages.dashboard.subtitle')"
    />

    <div class="p-4 lg:p-8 space-y-6">

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-stat-card
                :label="__('messages.dashboard.kpi_leads')"
                value="—"
                icon="users"
                :hint="__('messages.dashboard.kpi_hint')"
            />
            <x-stat-card
                :label="__('messages.dashboard.kpi_visits')"
                value="—"
                icon="calendar"
                :hint="__('messages.dashboard.kpi_hint')"
            />
            <x-stat-card
                :label="__('messages.dashboard.kpi_applications')"
                value="—"
                icon="document"
                :hint="__('messages.dashboard.kpi_hint')"
            />
            <x-stat-card
                :label="__('messages.dashboard.kpi_enrolled')"
                value="—"
                icon="check-badge"
                :hint="__('messages.dashboard.kpi_hint')"
            />
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <x-card :title="__('messages.dashboard.today_visits')">
                <x-state-empty
                    :hint="__('messages.state.empty_hint')"
                    icon="calendar"
                >
                    <x-slot name="actions">
                        <a href="{{ route('visits.index') }}" class="sf-btn sf-btn-primary sf-btn-sm">
                            {{ __('messages.dashboard.view_all') }}
                        </a>
                    </x-slot>
                </x-state-empty>
            </x-card>

            <x-card :title="__('messages.dashboard.recent_applications')">
                <x-state-empty
                    :hint="__('messages.state.empty_hint')"
                    icon="document"
                >
                    <x-slot name="actions">
                        <a href="{{ route('applications.index') }}" class="sf-btn sf-btn-primary sf-btn-sm">
                            {{ __('messages.dashboard.view_all') }}
                        </a>
                    </x-slot>
                </x-state-empty>
            </x-card>
        </div>

    </div>
</x-app-layout>