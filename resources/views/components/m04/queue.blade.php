@props([
    'activeTab', 'counts', 'canExport', 'filters', 'filterOptions' => [],
    'viewKeys' => [], 'viewLabels' => [], 'viewCounts' => [], 'currentView',
    'countText' => '', 'hasFilters' => false, 'team' => collect(),
])
@php
/*
 * إطار طوابير M04 (لوحة التصميم ص 20–23): رأس الموديول بتبويباته، العروض المحفوظة بعدّاداتها،
 * شرائح المرشحات (روابط GET حقيقية) وعدّ العرض، ثم المحتوى. لا ترشيح وهمي.
 */
$moduleName = __('messages.module.M04');
$query = request()->except(['page']);
$filterUrl = fn (string $key, $value) => route('applications.index', array_filter(
    array_merge($query, [$key => $value]),
    fn ($v) => $v !== null && $v !== '' && $v !== false
));
@endphp
<x-app-layout
    :active="'M04'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('applications.index')],
        ['label' => __('messages.applications.tabs.' . $activeTab)],
    ]"
>
    <x-slot name="header">
        @include('applications.m04._module_header', ['activeTab' => $activeTab, 'counts' => $counts, 'canExport' => $canExport, 'exportParams' => ['tab' => $activeTab]])
    </x-slot>

    <div class="px-4 lg:px-8 pb-8 space-y-4">
        <x-error-summary bag="filters" :title="__('messages.filters.summary_title')" :hint="__('messages.filters.summary_hint')" />
        @include('applications.m04._errors')

        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('m04.list.views_label') }}">
            @foreach ($viewKeys as $key)
                <a href="{{ $filterUrl('view', $key) }}" class="sf-status-chip !px-3 {{ $currentView === $key ? 'is-on' : '' }}" aria-pressed="{{ $currentView === $key ? 'true' : 'false' }}">
                    {{ $viewLabels[$key] }}
                    <span class="sf-status-count">{{ Number::format($viewCounts[$key] ?? 0) }}</span>
                </a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.applications.list.filters_label') }}">
            @foreach ($filterOptions as $key => [$label, $options])
                @include('leads._filter_pill', ['key' => $key, 'label' => $label, 'options' => $options, 'current' => $filters[$key] ?? null, 'url' => $filterUrl])
            @endforeach
            @if ($hasFilters)
                <a href="{{ route('applications.index', ['tab' => $activeTab, 'view' => $currentView]) }}" class="text-xs font-semibold text-primary-700 hover:underline px-1">{{ __('m04.list.clear') }}</a>
            @endif
            <span class="ms-auto text-sm text-muted" role="status">{{ $countText }}</span>
        </div>

        {{ $slot }}
    </div>

    @include('applications.m04._dialog', ['team' => $team])
</x-app-layout>
