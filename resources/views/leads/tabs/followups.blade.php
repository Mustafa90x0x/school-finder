{{--
    M02 — المتابعة والمهام (PDF ص 6). المهام كيان حقيقي (opportunity_tasks). شارة التبويب تعدّ المفتوحة وحدها؛
    الدلاء الأربعة قيمٌ لحقل الاستحقاق لا قوائم منفصلة — التأجيل ينقل الصف بينها ومجموع المفتوحة كما هو.
    المنجزة والملغاة تبقيان في السجل ولا تُحتسبان عملاً مستحقاً. لا تُسند مهمة على فرصة مغلقة،
    ومسؤول المهمة هو مسؤول فرصتها — ولوحة القواعد تقول ذلك محسوباً.
--}}
@php
    $query = request()->except(['page']);
    $viewUrl = fn (string $v) => route('leads.index', array_filter(array_merge(request()->except(['page', 'view']), ['tab' => 'followups', 'view' => $v === 'open' ? null : $v])));
    $filterUrl = fn (string $key, $value) => route('leads.index', array_filter(array_merge($query, [$key => $value]), fn ($v) => $v !== null && $v !== ''));
@endphp

<nav class="flex flex-wrap gap-1.5" aria-label="{{ __('m02.tasks.views_label') }}">
    @foreach (['open', 'overdue', 'today', 'this_week', 'later', 'done', 'cancelled', 'all'] as $v)
        <a href="{{ $viewUrl($v) }}" class="sf-chip {{ $tview === $v ? 'sf-chip-active' : '' }}" @if ($tview === $v) aria-current="true" @endif>
            {{ __('m02.tasks.views.'.$v) }}
            <span class="sf-tab-count">{{ Number::format($taskCounters[$v]) }}</span>
        </a>
    @endforeach
</nav>

<div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.leads.list.filters_label') }}">
    @include('leads._filter_pill', ['key' => 'assignee', 'label' => __('m02.tasks.cols.assignee'), 'current' => $filters['assignee'] ?? null, 'url' => $filterUrl,
        'options' => $team->pluck('name', 'id')->all()])
    @include('leads._filter_pill', ['key' => 'branch', 'label' => __('messages.leads.list.f_branch'), 'current' => $filters['branch'] ?? null, 'url' => $filterUrl,
        'options' => $branches->pluck('name', 'id')->all()])
    <button type="button" class="sf-filter-pill opacity-60 cursor-not-allowed" aria-disabled="true" title="{{ __('m01m02.tasks.type_why') }}">{{ __('m01m02.tasks.type') }} <x-icon name="chevron-down" class="w-3.5 h-3.5" /></button>
    <span class="ms-auto text-sm text-muted" role="status">{{ __('m02.tasks.count', ['count' => Number::format($tasks->total())]) }}</span>
</div>
<div class="sf-card px-5 py-3 flex items-start gap-3 text-xs text-muted leading-relaxed">
    <x-icon name="info" class="w-4 h-4 shrink-0 mt-0.5" />
    <p>{!! __('m01m02.tasks.note') !!}</p>
</div>

@php $showResult = in_array($tview, ['done', 'cancelled', 'all'], true); @endphp
<div class="space-y-4">
    <div class="sf-card overflow-hidden min-w-0">
        @if ($tasks->isEmpty())
            @if ($hasFilters || ! in_array($tview, ['open', 'all'], true))
                <x-state-filtered-empty icon="filter">
                    <x-slot name="actions">
                        <a href="{{ route('leads.index', ['tab' => 'followups']) }}" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.clear_filters') }}</a>
                    </x-slot>
                </x-state-filtered-empty>
            @else
                <x-state-empty icon="list-check" :title="__('m02.tasks.empty_title')" :hint="__('m02.tasks.empty_hint')">
                    @if ($canRecord)
                        <x-slot name="actions">
                            <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-open-new-task')">
                                <x-icon name="plus" class="w-4 h-4" /> {{ __('m02.tasks.create') }}
                            </button>
                        </x-slot>
                    @endif
                </x-state-empty>
            @endif
        @else
            <div class="overflow-x-auto">
                <table class="sf-table w-full text-sm min-w-[56rem]">
                    <thead>
                        <tr>
                            @foreach (array_merge(['task', 'lead', 'due', 'assignee', 'status'], $showResult ? ['result'] : []) as $col)
                                <th class="text-right whitespace-nowrap">{{ __('m02.tasks.cols.'.$col) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    @foreach ($tasks as $task)
                            @php $bucket = \App\Services\TaskService::bucket($task, null, $weekStart); @endphp
                        <tbody class="sf-row-group">
                            <tr class="align-top">
                                <td class="font-semibold">{{ $task->title }}</td>
                                <td>
                                    <a href="{{ route('leads.show', ['opportunity' => $task->opportunity_id, 'tab' => 'tasks']) }}" class="hover:text-primary-700">{{ $task->opportunity?->contact_name }}</a>
                                    <div class="text-xs text-muted">{{ $task->opportunity?->first_name }} @if ($task->opportunity?->grade) · {{ $task->opportunity->grade }} @endif @if ($task->opportunity?->branch) · {{ $task->opportunity->branch->name }} @endif</div>
                                </td>
                                <td class="whitespace-nowrap" @if ($task->due_at) title="{{ $task->due_at->format('Y-m-d H:i') }}" @endif>
                                    @if ($bucket)
                                        <span class="sf-badge {{ $bucket === 'overdue' ? 'badge-red' : ($bucket === 'today' ? 'badge-amber' : 'badge-gray') }}">{{ __('m02.task.buckets.'.$bucket) }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $task->assignee?->name ?? '—' }}
                                    @if ($task->assigned_to && (int) $task->assigned_to === (int) $task->opportunity?->assigned_to)
                                        <div class="text-[11px] text-muted">{{ __('m02.tasks.same_as_lead') }}</div>
                                    @endif
                                </td>
                                <td><x-status-badge :label="$task->status_label" :tone="$task->status_color" /></td>
                                @if ($showResult)
                                    <td class="max-w-[14rem] text-xs">{{ $task->result ?? ($task->cancel_reason ? __('m02.tasks.cancelled_because', ['reason' => $task->cancel_reason]) : '—') }}</td>
                                @endif
                            </tr>
                            <tr class="sf-lead-subrow">
                                <td colspan="{{ $showResult ? 6 : 5 }}" class="!pt-0">@include('leads._task_actions', ['task' => $task, 'canRecord' => $canRecord])</td>
                            </tr>
                        </tbody>
                    @endforeach
                </table>
            </div>
            <x-pagination :paginator="$tasks" :always="true" />
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
        <x-card>
            <h3 class="sf-card-title mb-2">{{ __('m02.tasks.panels.due') }}</h3>
            <dl class="divide-y divide-line text-sm">
                @foreach (['overdue', 'today', 'this_week', 'later'] as $b)
                    <div class="flex justify-between py-2"><dt>{{ __('m02.task.buckets.'.$b) }}</dt><dd class="bidi-ltr font-semibold">{{ $taskCounters[$b] }}</dd></div>
                @endforeach
                <div class="flex justify-between py-2 font-semibold"><dt>{{ __('m02.tasks.panels.open_total') }}</dt><dd class="bidi-ltr">{{ $taskCounters['open'] }}</dd></div>
            </dl>
            <p class="mt-2 text-[11px] text-muted">{{ __('m02.tasks.panels.due_hint') }}</p>
        </x-card>
        <x-card>
            <h3 class="sf-card-title mb-2">{{ __('m02.tasks.panels.record') }}</h3>
            <dl class="divide-y divide-line text-sm">
                <div class="flex justify-between py-2"><dt>{{ __('m02.tasks.views.open') }}</dt><dd class="bidi-ltr font-semibold">{{ $taskCounters['open'] }}</dd></div>
                <div class="flex justify-between py-2"><dt>{{ __('m02.tasks.views.done') }}</dt><dd class="bidi-ltr font-semibold">{{ $taskCounters['done'] }}</dd></div>
                <div class="flex justify-between py-2"><dt>{{ __('m02.tasks.views.cancelled') }}</dt><dd class="bidi-ltr font-semibold">{{ $taskCounters['cancelled'] }}</dd></div>
                <div class="flex justify-between py-2"><dt>{{ __('m02.tasks.panels.total') }}</dt><dd class="bidi-ltr font-semibold">{{ $taskCounters['all'] }}</dd></div>
            </dl>
            <p class="mt-2 text-[11px] text-muted">{{ __('m02.tasks.panels.record_hint') }}</p>
        </x-card>
        <x-card>
            <h3 class="sf-card-title mb-2">{{ __('m02.tasks.panels.rules') }}</h3>
            <dl class="divide-y divide-line text-sm">
                @foreach (['on_closed', 'assignee_mismatch', 'on_unassigned', 'postponed'] as $k)
                    <div class="flex justify-between py-2"><dt>{{ __('m02.tasks.rules.'.$k) }}</dt><dd class="bidi-ltr font-semibold">{{ $taskRules[$k] }}</dd></div>
                @endforeach
            </dl>
            <p class="mt-2 text-[11px] text-muted">{{ __('m02.tasks.panels.rules_hint') }}</p>
            @if (\App\Services\PermissionScopeService::can(auth()->user(), 'M11', 'screen'))
                <a href="{{ route('settings.index', ['tab' => 'leads']) }}" class="sf-btn sf-btn-secondary mt-3">{{ __('m01m02.tasks.open_rules') }}</a>
            @endif
        </x-card>
    </div>
</div>

{{-- إنشاء مهمة — على فرصة مفتوحة مُسندة (القاعدة نفسها في TaskService::creationBlocker) --}}
@if ($canRecord)
    <div x-data="{ open: new URLSearchParams(location.search).get('new_task') === '1', lead: '' }" x-on:sf-open-new-task.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="new-task-title">
                <form method="POST" :action="@js(url('/leads')) + '/' + lead + '/tasks'" class="p-5 space-y-4">
                    @csrf
                    <h2 id="new-task-title" class="text-sm font-semibold font-display">{{ __('m02.tasks.create') }}</h2>
                    <div>
                        <label for="new-task-lead" class="sf-field-label">{{ __('m02.tasks.cols.lead') }} <span class="text-red-500">*</span></label>
                        <select id="new-task-lead" x-model="lead" class="sf-input w-full" required>
                            <option value="">{{ __('messages.leads.list.choose_member') }}</option>
                            @foreach ($taskLeads as $l)
                                <option value="{{ $l->id }}">{{ $l->contact_name }} — {{ $l->reference }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[11px] text-muted">{{ __('m02.tasks.lead_hint') }}</p>
                    </div>
                    <x-form-field name="title" :label="__('m02.task.attributes.title')" id="new-task-title-input" required bag="m02" />
                    <x-form-field name="due_at" type="datetime-local" :label="__('m02.task.attributes.due_at')" id="new-task-due" required bag="m02" />
                    <x-form-field name="notes" type="textarea" :label="__('m02.task.attributes.notes')" id="new-task-notes" bag="m02" />
                    <div class="flex justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" :disabled="lead === ''">{{ __('m02.tasks.create') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
