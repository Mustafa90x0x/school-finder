{{--
    M09 S04 سجل التدقيق (ص 56). قراءة فقط: لا تعديل ولا حذف. مرشّحات حقيقية (المنفذ · نوع الإجراء · الموديول · الفترة)،
    وترقيم صفحات، و«لا نتائج» منفصلة عن «لا سجلات بعد». يحترم نطاق فروع القارئ.
--}}
@if ($auditDenied)
    <section class="mt-5 sf-card">
        <x-state-permission :title="__('m09m10.audit.perm_title')" :hint="__('m09m10.audit.perm_hint')" required-permission="m09.audit.view" />
    </section>
@else
@php
    $f = $auditFilters;
    $periods = config('m09m10.audit.periods');
    $isFiltered = ($f['actor'] ?? null) || ($f['action'] ?? null) || ($f['module'] ?? null) || ($f['period'] ?? '') !== (string) config('m09m10.audit.default_period');
@endphp

@php
    $auditFilterUrl = fn ($k, $v) => route('team.index', array_filter(
        array_merge(['tab' => 'audit'], \Illuminate\Support\Arr::only($f, ['actor', 'action', 'module', 'period']), [$k => $v]),
        fn ($x) => $x !== null && $x !== ''));
    $periodOptions = collect($periods)->mapWithKeys(fn ($d) => [(string) $d => __('m09m10.audit.filters.period_days', ['n' => $d])])->all()
        + ['all' => __('m09m10.audit.filters.period_all')];
@endphp
{{-- المرشّحات حبّات بسهم كما في التصميم (روابط GET، تعمل بلا JavaScript). --}}
<div class="flex flex-wrap items-center gap-2 pt-4 pb-3">
    <x-m09m10.filter-pill key="actor" :label="__('m09m10.audit.filters.actor')" :options="$auditActors->pluck('name', 'id')->all()" :current="$f['actor'] ?? null" :url="$auditFilterUrl" />
    <x-m09m10.filter-pill key="action" :label="__('m09m10.audit.filters.action')" :options="$auditActions->all()" :current="$f['action'] ?? null" :url="$auditFilterUrl" />
    <x-m09m10.filter-pill key="module" :label="__('m09m10.audit.filters.module')" :options="collect($modules)->mapWithKeys(fn ($m, $code) => [$code => __('messages.module.'.$code)])->all()" :current="$f['module'] ?? null" :url="$auditFilterUrl" />
    <x-m09m10.filter-pill key="period" :label="__('m09m10.audit.filters.period')" :options="$periodOptions" :current="$f['period'] ?? null" :url="$auditFilterUrl" :fixed="true" />
    @if ($isFiltered)
        <a href="{{ route('team.index', ['tab' => 'audit']) }}" class="text-xs font-semibold text-primary-700 hover:underline">{{ __('m09m10.common.clear_filters') }}</a>
    @endif
    <span class="flex-1"></span>
    <span class="text-xs text-muted">{{ __('m09m10.audit.oldest') }}</span>
</div>

<div class="flex flex-col xl:flex-row gap-5 items-start pt-2">
    <div class="flex-1 min-w-0 w-full">
        <section class="sf-card overflow-hidden" aria-labelledby="m09-audit-h">
            <h2 id="m09-audit-h" class="sr-only">{{ __('messages.team.tabs.audit') }}</h2>
            <x-m09m10.strip>{{ __('m09m10.audit.strip') }}</x-m09m10.strip>
            @if (! $auditHasAny)
                <x-state-empty icon="document" :title="__('m09m10.audit.empty_title')" :hint="__('m09m10.audit.empty_hint')" />
            @elseif ($auditLogs->isEmpty())
                <x-state-filtered-empty :title="__('m09m10.common.no_results_title')" :hint="__('m09m10.audit.no_results_hint')">
                    <x-slot name="actions"><a href="{{ route('team.index', ['tab' => 'audit', 'period' => 'all']) }}" class="sf-btn sf-btn-secondary">{{ __('m09m10.common.clear_filters') }}</a></x-slot>
                </x-state-filtered-empty>
            @else
                <div class="relative overflow-x-auto">
                    <table class="sf-table">
                        <thead><tr>
                            @foreach (['time', 'actor', 'action', 'record', 'change', 'reason'] as $c)
                                <th scope="col" @class(['!px-5' => $loop->first])>{{ __('m09m10.audit.cols.'.$c) }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($auditLogs as $log)
                                <tr>
                                    <td class="!px-5 text-muted whitespace-nowrap">{{ $log->created_at?->translatedFormat('j F H:i') }}</td>
                                    <td class="font-semibold whitespace-nowrap">{{ $log->user?->name ?? __('m09m10.audit.system') }}</td>
                                    <td class="whitespace-nowrap">{{ \App\Services\Team\AuditTrailService::actionLabel($log->action) }}</td>
                                    <td class="text-xs">{{ $log->entity_label ?? '—' }}</td>
                                    <td class="text-xs">{{ \App\Services\Team\AuditTrailService::changeSummary($log) }}</td>
                                    <td class="text-xs text-muted">{{ \App\Services\Team\AuditTrailService::reason($log) ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-t border-[#EEEBE4] text-[13px] text-muted">
                    <span>{{ __('m09m10.common.range', ['from' => $auditLogs->firstItem(), 'to' => $auditLogs->lastItem(), 'total' => $auditLogs->total()]) }}</span>
                    <div class="flex gap-2">
                        @if ($auditLogs->onFirstPage())
                            <button type="button" class="sf-btn sf-btn-secondary" disabled>{{ __('m09m10.common.previous') }}</button>
                        @else
                            <a href="{{ $auditLogs->previousPageUrl() }}" class="sf-btn sf-btn-secondary">{{ __('m09m10.common.previous') }}</a>
                        @endif
                        @if ($auditLogs->hasMorePages())
                            <a href="{{ $auditLogs->nextPageUrl() }}" class="sf-btn sf-btn-secondary">{{ __('m09m10.common.next') }}</a>
                        @else
                            <button type="button" class="sf-btn sf-btn-secondary" disabled>{{ __('m09m10.common.next') }}</button>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    </div>

    <aside class="w-full xl:w-[340px] shrink-0 flex flex-col gap-4" aria-label="{{ __('m09m10.common.rules') }}">
        <x-m09m10.side-card :title="__('m09m10.audit.side.always_title')">
            <x-m09m10.kv :k="__('m09m10.audit.side.role_scope')">{{ __('m09m10.audit.side.yes') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.audit.side.decision')">{{ __('m09m10.audit.side.yes') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.audit.side.capacity')">{{ __('m09m10.audit.side.yes') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.audit.side.campaign')">{{ __('m09m10.audit.side.yes') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.audit.side.export')">{{ __('m09m10.audit.side.policy') }}</x-m09m10.kv>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.audit.side.export_title')">
            <x-m09m10.note>{{ __('m09m10.audit.side.export_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.audit.side.retention_title')">
            <x-m09m10.kv :k="__('m09m10.audit.side.retention')" :muted="true">{{ __('m09m10.audit.side.retention_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.audit.side.retention_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
    </aside>
</div>
@endif
