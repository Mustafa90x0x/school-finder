@php
/*
 * M04 S01 — كل الطلبات (لوحة التصميم ص 6): تبويبات الموديول، العروض بعدّاداتها (المعالجة)،
 * شرائح المرشحات، وجدول بصف إجراءات تحت كل طلب: إسناد · إرسال للتقييم · تصدير —
 * الزر الممنوع يظهر معطّلًا ومعه سببه. ست طلبات لكل صفحة.
 */
use App\Http\Controllers\ApplicationController;
use App\Services\M04\AdmissionState;

$moduleName = __('messages.module.M04');
$query = request()->except(['page']);
$filterUrl = fn (string $key, $value) => route('applications.index', array_filter(
    array_merge($query, [$key => $value]),
    fn ($v) => $v !== null && $v !== '' && $v !== false
));
$filterOptions = [
    'branch' => $branches->pluck('name', 'id')->all(),
    'grade' => $grades->mapWithKeys(fn ($g) => [$g => $g])->all(),
    'assignee' => ['none' => __('messages.applications.list.unassigned')] + $team->pluck('name', 'id')->all(),
    'source' => collect(config('schoolfinder.opportunity.channels', []))->mapWithKeys(fn ($c) => [$c => __('messages.leads.channels.' . $c)])->all(),
];
$currentStage = $filters['stage'];
$legacyStatus = $filters['status'];
$names = ['assign' => __('m04.actions.assign'), 'send_eval' => __('m04.actions.send_eval'), 'export' => __('m04.actions.export')];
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
        @include('applications.m04._module_header', ['exportParams' => array_filter(['status' => $legacyStatus, 'stage' => $currentStage])])
    </x-slot>

    <div class="px-4 lg:px-8 pb-8 space-y-4">
        <x-error-summary bag="filters" :title="__('messages.filters.summary_title')" :hint="__('messages.filters.summary_hint')" />
        @include('applications.m04._errors')

        {{-- العروض بعدّاداتها: حالة المعالجة --}}
        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('m04.list.views_label') }}">
            @php $allOn = $currentStage === null && $legacyStatus === null; @endphp
            <a href="{{ $filterUrl('stage', null) }}" class="sf-status-chip !px-3 {{ $allOn ? 'is-on' : '' }}" aria-pressed="{{ $allOn ? 'true' : 'false' }}">
                {{ __('m04.list.all') }}
                <span class="sf-status-count">{{ Number::format($stageCounts['all']) }}</span>
            </a>
            @foreach (AdmissionState::STAGES as $key)
                <a href="{{ route('applications.index', array_filter(array_merge(\Illuminate\Support\Arr::except($query, ['status']), ['stage' => $key]))) }}" class="sf-status-chip !px-3 {{ $currentStage === $key ? 'is-on' : '' }}" aria-pressed="{{ $currentStage === $key ? 'true' : 'false' }}">
                    {{ __('m04.stage.' . $key) }}
                    <span class="sf-status-count">{{ Number::format($stageCounts[$key]) }}</span>
                </a>
            @endforeach
            @if ($legacyStatus)
                {{-- رابط قديم (?status=) من الرئيسية: يبقى صالحًا ويُعرض كمرشح نشط --}}
                <a href="{{ $filterUrl('status', null) }}" class="sf-status-chip is-on" aria-pressed="true">
                    {{ __('messages.applications.list.s_' . $legacyStatus) }}
                    <x-icon name="x" class="w-3.5 h-3.5" />
                </a>
            @endif
        </div>

        {{-- شرائح المرشحات + العدد --}}
        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.applications.list.filters_label') }}">
            @foreach (['branch', 'grade', 'assignee', 'source'] as $key)
                @include('leads._filter_pill', [
                    'key' => $key,
                    'label' => __('messages.applications.list.f_' . $key),
                    'options' => $filterOptions[$key],
                    'current' => $filters[$key] ?? null,
                    'url' => $filterUrl,
                ])
            @endforeach

            <form method="GET" action="{{ route('applications.index') }}" class="sf-filter-pill !py-0 !pe-1">
                @foreach (collect($query)->except('search') as $k => $v)
                    @if (! is_array($v))
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endif
                @endforeach
                <x-icon name="search" class="w-3.5 h-3.5 text-muted" />
                <input type="search" name="search" value="{{ $search }}"
                       class="w-36 border-0 bg-transparent p-0 text-[0.8125rem] focus:ring-0"
                       placeholder="{{ __('messages.applications.search_placeholder') }}" aria-label="{{ __('messages.common.search') }}">
            </form>

            @if ($hasFilters)
                <a href="{{ route('applications.index', array_filter(['stage' => $currentStage])) }}" class="text-xs font-semibold text-primary-700 hover:underline px-1">{{ __('m04.list.clear') }}</a>
            @endif

            <span class="ms-auto text-sm text-muted" role="status">
                {{ trans_choice('m04.list.count_apps', $applications->total(), ['count' => Number::format($applications->total())]) }}
            </span>
        </div>

        <section class="sf-card overflow-hidden" aria-label="{{ __('messages.applications.tabs.all') }}">
            @if ($applications->isEmpty())
                @if ($hasFilters || $currentStage || $legacyStatus)
                    <x-state-filtered-empty icon="filter" :title="__('m04.list.no_results_title')" :hint="__('m04.list.no_results_hint')">
                        <x-slot name="actions">
                            <a href="{{ route('applications.index') }}" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m04.list.clear') }}</a>
                        </x-slot>
                    </x-state-filtered-empty>
                @else
                    <x-state-empty icon="document" :title="__('m04.list.empty_title')" :hint="__('m04.list.empty_hint')" />
                @endif
            @else
                <div class="overflow-x-auto">
                    <table class="sf-table w-full text-sm">
                        <thead>
                            <tr>
                                <th scope="col" class="text-start">{{ __('m04.list.col_reference') }}</th>
                                <th scope="col" class="text-start">{{ __('m04.list.col_student') }}</th>
                                <th scope="col" class="text-start">{{ __('m04.list.col_guardian') }}</th>
                                <th scope="col" class="text-start">{{ __('m04.list.col_branch_grade_year') }}</th>
                                <th scope="col" class="text-start">{{ __('m04.list.col_processing') }}</th>
                                <th scope="col" class="text-start">{{ __('m04.list.col_decision_enrollment') }}</th>
                                <th scope="col" class="text-start">{{ __('m04.list.col_gaps') }}</th>
                                <th scope="col" class="text-start">{{ __('m04.list.col_owner_next') }}</th>
                            </tr>
                        </thead>
                        @foreach ($applications as $application)
                            @php
                                $stage = AdmissionState::stageCell($application);
                                $decision = AdmissionState::decisionCell($application);
                                $enrollment = AdmissionState::enrollmentCell($application);
                                $gaps = AdmissionState::gaps($application);
                                $evalWhy = match ($stage['key']) {
                                    'ready_for_eval' => '',
                                    'in_eval' => __('m04.why.app_in_eval_already'),
                                    'withdrawn' => __('m04.why.app_withdrawn_no_eval'),
                                    'ready_for_decision' => __('m04.why.app_past_eval'),
                                    default => __('m04.why.app_not_ready_for_eval', ['stage' => $stage['label']]),
                                };
                                $acts = [
                                    'assign' => ['ok' => $canWrite && $application->status !== 'withdrawn', 'why' => $application->status === 'withdrawn' ? __('m04.why.app_withdrawn') : __('m04.why.no_record_permission')],
                                    'send_eval' => ['ok' => $canWrite && $evalWhy === '', 'why' => $evalWhy ?: __('m04.why.no_record_permission')],
                                    'export' => ['ok' => $canExport, 'why' => __('m04.why.no_export_permission')],
                                ];
                            @endphp
                            <tbody class="border-b border-line">
                                <tr class="[&>td]:border-b-0">
                                    <td class="whitespace-nowrap align-top">
                                        <a href="{{ route('applications.show', $application) }}" class="font-semibold text-primary-700 underline underline-offset-2" dir="ltr">{{ $application->reference }}</a>
                                    </td>
                                    <td class="font-semibold text-ink align-top">{{ $application->full_name ?: '—' }}</td>
                                    <td class="align-top">
                                        @if ($application->opportunity)
                                            <a href="{{ route('leads.show', $application->opportunity) }}" class="text-primary-700 underline underline-offset-2">{{ $application->guardian_name ?: '—' }}</a>
                                        @else
                                            <span>{{ $application->guardian_name ?: '—' }}</span>
                                        @endif
                                        <div class="text-xs text-muted">{{ ApplicationController::sourceLabel($application) }}</div>
                                    </td>
                                    <td class="align-top">
                                        <div class="text-ink">{{ $application->grade ?: '—' }}</div>
                                        <div class="text-xs text-muted">{{ $application->branch?->name }}</div>
                                        <div class="text-xs text-muted bidi-ltr">{{ $application->academicYear?->name }}</div>
                                    </td>
                                    <td class="align-top">@include('applications.m04._badge', $stage)</td>
                                    <td class="align-top">
                                        <div class="flex flex-col items-start gap-1">
                                            @if ($decision)
                                                @include('applications.m04._badge', $decision)
                                            @else
                                                <span class="text-xs text-muted">{{ __('m04.decision.none') }}</span>
                                            @endif
                                            @if ($enrollment)
                                                @include('applications.m04._badge', $enrollment)
                                            @else
                                                <span class="text-xs text-muted">{{ __('m04.enrollment.not_started_long') }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="align-top">
                                        @if ($gaps === null)
                                            <span class="text-muted">—</span>
                                        @elseif ($gaps['tone'] === 'muted')
                                            <span class="text-xs text-muted">{{ $gaps['label'] }}</span>
                                        @else
                                            <span class="text-xs font-semibold text-amber-800">{{ $gaps['label'] }}</span>
                                        @endif
                                    </td>
                                    <td class="align-top">
                                        <div class="text-xs text-ink">{{ $application->assignee?->name ?? __('m04.list.unassigned') }}</div>
                                        <div class="text-xs text-muted">{{ AdmissionState::next($application) ?? '—' }}</div>
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="8" class="!pt-0">
                                        <div class="flex flex-wrap justify-start gap-2">
                                            @include('applications.m04._action', ['name' => $names['assign'], 'state' => $acts['assign'],
                                                'dialog' => ['kind' => 'assign', 'action' => route('applications.m04.assign', $application), 'title' => __('m04.list.assign_to', ['ref' => $application->reference]), 'value' => $application->assigned_to]])
                                            @include('applications.m04._action', ['name' => $names['send_eval'], 'state' => $acts['send_eval'], 'primary' => true,
                                                'post' => route('applications.m04.send_eval', $application)])
                                            @include('applications.m04._action', ['name' => $names['export'], 'state' => $acts['export'],
                                                'href' => route('applications.export', ['application' => $application->id])])
                                        </div>
                                        @include('applications.m04._blocked', ['line' => AdmissionState::blockedLine($acts, $names)])
                                    </td>
                                </tr>
                            </tbody>
                        @endforeach
                    </table>
                </div>

                @include('applications.m04._pager', ['paginator' => $applications])
            @endif
            <p class="px-4 pb-4 text-xs text-muted">{{ __('m04.list.gaps_note') }}</p>
        </section>
    </div>

    @include('applications.m04._dialog', ['team' => $team])
</x-app-layout>
