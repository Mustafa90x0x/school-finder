@php
$moduleName = __('messages.module.M05');
$tabQuery = fn (string $key) => array_filter([
    'tab' => $key,
    'year' => request('year'),
    'branch' => request('branch'),
]);
@endphp

<x-app-layout
    :active="'M05'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('seats.index')],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$moduleName">
            <x-slot name="actions">
                @include('seats.m05._actions')
            </x-slot>
            <x-slot name="tabs">
                <x-tabs
                    :label="__('m05.tabs_label')"
                    :items="[
                        ['key' => 'capacity',     'label' => __('messages.seats.tabs.capacity'),     'url' => route('seats.index', $tabQuery('capacity'))],
                        ['key' => 'reservations', 'label' => __('messages.seats.tabs.reservations'), 'url' => route('seats.index', $tabQuery('reservations'))],
                        ['key' => 'fees',         'label' => __('messages.seats.tabs.fees'),         'url' => route('seats.index', $tabQuery('fees'))],
                        ['key' => 'discounts',    'label' => __('messages.seats.tabs.discounts'),    'url' => route('seats.index', $tabQuery('discounts'))],
                    ]"
                    :active="$tab"
                />
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8 space-y-4">
        {{-- S-3/S-4: مرشح مرفوض لم يُطبَّق — App\Http\Requests\Filters --}}
        <x-error-summary bag="filters" :title="__('messages.filters.summary_title')" :hint="__('messages.filters.summary_hint')" />

        @php $m05Errors = $errors->getBag('m05'); @endphp
        @if ($m05Errors->any() || $errors->has('capacity_form') || $errors->has('approved') || $errors->has('registration'))
            @if ($m05Errors->has('conflict'))
                <div class="sf-card border-amber-300 bg-amber-50 px-4 py-3 flex flex-wrap items-center gap-3" role="alert">
                    <x-icon name="flag" class="w-5 h-5 text-amber-700" />
                    <div class="flex-1 min-w-0">
                        <div class="text-sm font-semibold">{{ __('m05.conflict_title') }}</div>
                        <div class="text-xs text-muted">{{ $m05Errors->first('conflict') }}</div>
                    </div>
                    <a href="{{ request()->fullUrl() }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m05.reload') }}</a>
                </div>
            @else
                <div class="sf-card border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                    <div class="font-semibold mb-1">{{ __('m05.action_failed') }}</div>
                    <ul class="list-disc ps-5 space-y-0.5 text-xs">
                        @foreach (array_unique([...$m05Errors->all(), ...$errors->get('capacity_form'), ...$errors->get('approved'), ...$errors->get('registration')]) as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endif

        @switch($tab)
            @case('reservations')
                @include('seats.m05.holds')
                @break
            @case('fees')
                @include('seats.m05.fees')
                @break
            @case('discounts')
                @include('seats.m05.discounts')
                @break
            @default
                @include('seats.m05.matrix')
        @endswitch
    </div>
</x-app-layout>
