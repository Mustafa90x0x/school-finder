@php
/*
 * M08 التقارير والتحليلات — لوحة التصميم ص 45–52.
 * كل رقم من القاعدة بنطاق فروع المستخدم؛ ما بين [ ] قرار معلق يُعرض كما هو.
 */
$moduleName = __('m08.title');
$isSaved = $tab === 'saved';
$exportWhy = ! $canExport ? __('m08.why.no_export') : (! $isSaved && ! $hasData ? __('m08.why.no_data_export') : null);
$currentQuery = $isSaved ? [] : array_filter([
    'branch' => $filters['branch'] ?? null,
    'campaign' => $filters['campaign'] ?? null,
    'year' => $filters['year'] ?? null,
    'period' => ($filters['period'] ?? 'all') !== 'all' ? $filters['period'] : null,
    'from' => $filters['from'] ?? null,
    'to' => $filters['to'] ?? null,
], fn ($v) => $v !== null);
@endphp

<x-app-layout
    :active="'M08'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('reports.index')],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$moduleName">
            <x-slot name="actions">
                @if ($isSaved)
                    <button type="button" class="sf-btn sf-btn-secondary" disabled aria-disabled="true" title="{{ __('m08.why.import') }}" aria-describedby="m08-why-import">{{ __('m08.actions.import') }}</button>
                    <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-confirm-open', 'm08-save')">{{ __('m08.actions.save_current') }}</button>
                @else
                    @if ($exportWhy)
                        <button type="button" class="sf-btn sf-btn-secondary" disabled aria-disabled="true" title="{{ $exportWhy }}" aria-describedby="m08-why-export">
                            <x-icon name="download" class="w-4 h-4" />{{ __('m08.actions.download') }}
                        </button>
                        <span id="m08-why-export" class="sr-only">{{ $exportWhy }}</span>
                    @else
                        <a href="{{ route('reports.export', ['tab' => $tab] + $currentQuery) }}" class="sf-btn sf-btn-secondary">
                            <x-icon name="download" class="w-4 h-4" />{{ __('m08.actions.download') }}
                        </a>
                    @endif
                    <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('sf-confirm-open', 'm08-save')">{{ __('m08.actions.save') }}</button>
                @endif
            </x-slot>
            <x-slot name="tabs">
                <x-tabs
                    :label="__('m08.tabs_label')"
                    :items="array_map(fn ($key) => ['key' => $key, 'label' => __('m08.tabs.' . $key), 'url' => route('reports.index', ['tab' => $key])], $tabs)"
                    :active="$tab"
                />
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8">
        @if (session('status'))
            <div class="mb-3 rounded-xl border border-green-100 bg-green-100/60 px-4 py-2 text-sm text-green-700" role="status">{{ session('status') }}</div>
        @endif
        <x-error-summary bag="m08" />
        @if (session('m08_filter_invalid'))
            <p class="mb-2 text-xs text-amber-700" role="status">{{ __('m08.filters.invalid') }}</p>
        @endif

        @if ($isSaved)
            @include('reports.screens.saved')
        @else
            @include('reports.partials.filters')

            @switch($tab)
                @case('funnel') @include('reports.screens.funnel') @break
                @case('sources') @include('reports.screens.sources') @break
                @case('team') @include('reports.screens.team') @break
                @case('visits') @include('reports.screens.visits') @break
                @case('applications') @include('reports.screens.applications') @break
                @case('capacity') @include('reports.screens.capacity') @break
                @default @include('reports.screens.overview')
            @endswitch
        @endif
    </div>

    {{-- حفظ التقرير: يُحفظ الإعداد (الشاشة + المرشحات) لا النتائج. --}}
    <x-confirmation-dialog
        name="m08-save"
        :action="route('reports.saved.store')"
        :title="__('m08.saved.dialog_title')"
        :message="__('m08.saved.dialog_message')"
        :confirm-label="__('m08.actions.save')"
        :open="$errors->getBag('m08')->has('name') || $errors->getBag('m08')->has('visibility')"
    >
        <div>
            <label for="m08-save-name" class="sf-label">{{ __('m08.saved.name') }} <span class="text-red-700">*</span></label>
            <input id="m08-save-name" name="name" type="text" maxlength="120" required class="sf-input w-full" value="{{ old('name') }}">
        </div>
        @if ($isSaved)
            <div>
                <label for="m08-save-tab" class="sf-label">{{ __('m08.saved.screen') }}</label>
                <select id="m08-save-tab" name="tab" class="sf-input w-full">
                    @foreach ($screens as $screen)
                        <option value="{{ $screen }}">{{ __('m08.tabs.'.$screen) }}</option>
                    @endforeach
                </select>
            </div>
        @else
            <input type="hidden" name="tab" value="{{ $tab }}">
            @foreach ($currentQuery as $key => $value)
                <input type="hidden" name="filters[{{ $key }}]" value="{{ $value }}">
            @endforeach
            <p class="text-xs text-muted">{{ __('m08.saved.saved_filters', ['scope' => $scopeLabel]) }}</p>
        @endif
        <fieldset>
            <legend class="sf-label">{{ __('m08.saved.visibility') }}</legend>
            <label class="flex items-center gap-2 text-sm py-1"><input type="radio" name="visibility" value="private" checked> {{ __('m08.saved.visibility_private') }}</label>
            <label class="flex items-center gap-2 text-sm py-1"><input type="radio" name="visibility" value="team"> {{ __('m08.saved.visibility_team') }}</label>
        </fieldset>
    </x-confirmation-dialog>
</x-app-layout>
