@php
/*
 * M02 S06 — ملف العميل: رأس بالاسم والشارات ورقم الفرصة، أزرار الإجراءات، صف الحقائق،
 * ثم تبويبات السجل الستة. تبويب «التقديم» يحمل النموذج الموحد (11 حقلاً) دون مغادرة الملف.
 */
$moduleName = __('messages.module.M02');
$fileCrumb = __('messages.leads.file.crumb');
$waNumber = preg_replace('/\D+/', '', (string) $lead->phone);
$initial = mb_substr(trim((string) $lead->contact_name), 0, 1);
// fx3-leads (ص 11): شارة التبويب = عدد صفوف مهام الفرصة (كما في الاستفسارات والزيارات)، لا النشطة وحدها.
$tasksCount = $lead->tasks->count() ?: null;
$denied = collect([
    __('m02.file.actions.mark_ready') => $readyWhy,
    __('m02.file.actions.start_application') => $applyWhy,
])->filter()->map(fn ($why, $label) => $label.': '.$why);
$tabUrl = fn (string $t) => route('leads.show', ['opportunity' => $lead, 'tab' => $t]);
@endphp

<x-app-layout
    :active="'M02'"
    title="{{ $lead->contact_name }} — {{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('leads.index')],
        ['label' => $fileCrumb, 'url' => route('leads.show', $lead)],
    ]"
>
    <x-slot name="header">
        <div class="px-4 lg:px-8 pt-5 lg:pt-6 pb-4">
            <a href="{{ route('leads.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-primary-700 hover:underline">
                <x-icon name="arrow-left" class="w-3.5 h-3.5 rotate-180" />
                {{ __('messages.leads.file.back') }}
            </a>

            <div class="mt-3 flex items-center gap-3.5 min-w-0">
                <span class="sf-avatar-lg" aria-hidden="true">{{ $initial }}</span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-2xl lg:text-[1.75rem] font-bold font-display leading-tight">{{ $lead->contact_name }}</h1>
                        <x-status-badge :label="$lead->crm_stage_label" :tone="$outcome['closed'] ? 'gray' : $lead->crm_stage_color" />
                        <span class="sf-badge {{ $outcome['closed'] ? 'badge-red' : 'badge-gray' }}">{{ __('messages.leads.outcome.label', ['label' => $outcome['label']]) }}</span>
                        @unless ($completeness['complete'])
                            <span class="sf-badge badge-amber" title="{{ collect($completeness['missing'])->map(fn ($m) => __('m02.completeness.missing.'.$m))->implode(' · ') }}">{{ __('m02.completeness.incomplete') }}</span>
                        @endunless
                    </div>
                    <p class="mt-1 text-sm text-muted">
                        {{ $lead->guardian_role_label }}@if (filled($lead->first_name)) {{ $lead->first_name }}@endif · {{ __('messages.leads.export_cols.reference') }}
                        <span class="bidi-ltr">{{ $lead->reference }}</span>
                    </p>
                </div>
            </div>

            {{-- شريط الأفعال (لوحة التصميم ص 5، 8–11) + «إجراءات» (ص 7): كل فعل حقيقي أو معطّل بسببه --}}
            <div class="mt-4 border-t border-line pt-4 flex flex-wrap items-center gap-2" x-data="{ acts: false }" @keydown.escape="acts = false">
                <a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="sf-btn sf-btn-secondary sf-btn-sm">
                    <x-icon name="whatsapp" class="w-4 h-4" /><span class="bidi-ltr">WhatsApp</span>
                </a>
                <a href="{{ $tabUrl('visits') }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ $upcomingVisit ? __('messages.leads.file.view_visit') : __('messages.leads.file.schedule_visit') }}</a>
                <x-action-button variant="secondary" size="sm" :disabled="$callWhy !== null" :reason="$callWhy" reason-display="hidden"
                    x-data x-on:click="$dispatch('sf-open-call')">{{ __('m01m02.calls.log') }}</x-action-button>
                <x-action-button variant="secondary" size="sm" :disabled="! $canRecord" :reason="$canRecord ? null : __('m02.inquiry.reasons.no_permission')" reason-display="hidden"
                    x-data x-on:click="$dispatch('sf-open-note')">{{ __('messages.leads.file.add_note') }}</x-action-button>
                <x-action-button variant="secondary" size="sm" :disabled="$taskWhy !== null" :reason="$taskWhy" reason-display="hidden"
                    x-data x-on:click="$dispatch('sf-open-task')">{{ __('messages.leads.file.create_task') }}</x-action-button>
                @if ($applyWhy === null)
                    <form method="POST" action="{{ route('leads.application.start', $lead) }}">
                        @csrf
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m01m02.file.start_application') }}</button>
                    </form>
                @else
                    <x-action-button variant="secondary" size="sm" :disabled="true" :reason="$applyWhy" reason-display="hidden">{{ __('m01m02.file.start_application') }}</x-action-button>
                @endif

                <div class="relative">
                    <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" @click="acts = !acts" :aria-expanded="acts.toString()" aria-controls="sf-lead-acts">{{ __('m01m02.file.actions') }}</button>
                    <div id="sf-lead-acts" x-cloak x-show="acts" x-transition.opacity @click.outside="acts = false"
                         class="absolute start-0 z-30 mt-2 w-[26rem] max-w-[90vw] sf-card shadow-pop p-4 space-y-3 text-start" role="group" aria-label="{{ __('m01m02.file.actions_title') }}">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold">{{ __('m01m02.file.actions_title') }}</span>
                            <button type="button" class="text-xs text-primary-700" @click="acts = false">{{ __('messages.common.close') }}</button>
                        </div>
                        <div class="text-xs font-semibold text-muted">{{ __('m01m02.file.action_label') }}</div>
                        <div class="flex flex-wrap gap-1.5">
                            @if ($readyWhy === null)
                                <form method="POST" action="{{ route('leads.ready', $lead) }}">
                                    @csrf
                                    <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m02.file.actions.mark_ready') }}</button>
                                </form>
                            @else
                                <x-action-button variant="secondary" size="sm" :disabled="true" :reason="$readyWhy" reason-display="hidden">{{ __('m02.file.actions.mark_ready') }}</x-action-button>
                            @endif
                            <x-action-button variant="secondary" size="sm" :disabled="! $canRecord" :reason="$canRecord ? null : __('m02.inquiry.reasons.no_permission')" reason-display="hidden"
                                x-data x-on:click="$dispatch('sf-open-assignee')">{{ $lead->assigned_to ? __('m02.file.actions.change_assignee') : __('m01m02.file.assign') }}</x-action-button>
                            @if ($lead->isClosed())
                                @if ($canRecord)
                                    <form method="POST" action="{{ route('leads.reopen', $lead) }}">
                                        @csrf
                                        <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m02.file.actions.reopen') }}</button>
                                    </form>
                                @else
                                    <x-action-button variant="secondary" size="sm" :disabled="true" :reason="__('m02.inquiry.reasons.no_permission')" reason-display="hidden">{{ __('m02.file.actions.reopen') }}</x-action-button>
                                @endif
                            @elseif ($closeWhy === null)
                                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('sf-confirm-open', 'close-lead')">{{ __('m02.file.actions.close') }}</button>
                            @else
                                <x-action-button variant="secondary" size="sm" :disabled="true" :reason="$closeWhy" reason-display="hidden">{{ __('m02.file.actions.close') }}</x-action-button>
                            @endif
                            <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="acts = false; $dispatch('sf-open-edit')">{{ __('messages.leads.file.edit') }}</button>
                        </div>
                        @if ($canRecord && $allowedStages !== [])
                            <form method="POST" action="{{ route('leads.stage', $lead) }}" class="flex items-end gap-2">
                                @csrf
                                @method('PATCH')
                                <div class="flex-1">
                                    <label for="lead-stage" class="sf-label !text-xs">{{ __('m02.file.actions.change_stage') }}</label>
                                    <select id="lead-stage" name="crm_stage" class="sf-input mt-1">
                                        @foreach ($allowedStages as $st)
                                            <option value="{{ $st }}">{{ __('m02.stages.'.$st) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m02.file.actions.change_stage') }}</button>
                            </form>
                        @endif
                        @if ($denied->isNotEmpty())
                            <p class="text-[11px] text-muted">{{ __('messages.ui.blocked_prefix') }} — {{ $denied->implode(' · ') }}</p>
                        @endif
                        <div class="text-xs font-semibold text-muted">{{ __('m01m02.file.journey') }}</div>
                        @php
                            $journey = \App\Services\OpportunityService::crmStageKeys();
                            $curIdx = array_search($lead->crm_stage, $journey, true);
                        @endphp
                        <ol class="flex flex-wrap gap-1.5 text-xs" aria-label="{{ __('m01m02.file.journey') }}">
                            @foreach ($journey as $i => $st)
                                <li class="sf-badge {{ $i === $curIdx ? 'badge-teal' : ($i < $curIdx ? 'badge-green' : 'badge-gray') }}" @if ($i === $curIdx) aria-current="step" @endif>
                                    <span aria-hidden="true">{{ $i < $curIdx ? '✓' : ($i === $curIdx ? '●' : '○') }}</span> {{ __('m02.stages.'.$st) }}
                                </li>
                            @endforeach
                        </ol>
                        <p class="text-[11px] text-muted">{{ __('m02.file.stage_hint') }}</p>
                    </div>
                </div>
            </div>
            <p class="mt-2 text-[11px] text-muted">{{ __('m02.file.audit_note') }}</p>

            {{-- صف الحقائق --}}
            <dl class="sf-facts mt-5" aria-label="{{ __('messages.leads.file.facts_label') }}">
                <div>
                    <dt>{{ __('messages.leads.file.f_grade_branch') }}</dt>
                    <dd>{{ $lead->grade ?? __('m02.list.not_set') }} · {{ $lead->branch?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>{{ __('messages.leads.file.f_year') }}</dt>
                    <dd class="bidi-ltr text-start">{{ $lead->academicYear?->name ?? __('m02.list.not_set') }}</dd>
                </div>
                <div>
                    <dt>{{ __('messages.leads.file.f_assignee') }}</dt>
                    <dd>
                        @if ($lead->assignee)
                            {{ $lead->assignee->name }}
                        @else
                            <span class="sf-badge badge-amber">{{ __('messages.leads.file.unassigned') }}</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>{{ __('messages.leads.file.f_source') }}</dt>
                    <dd>{{ __('messages.leads.channels.' . $lead->source) }} · {{ $lead->campaign?->name ?? __('messages.leads.list.no_campaign') }}</dd>
                </div>
                <div>
                    <dt>{{ __('messages.leads.file.f_next') }}</dt>
                    <dd class="{{ $nextAction['overdue'] ? 'text-red-700' : '' }}">{{ $nextAction['label'] }}</dd>
                </div>
            </dl>

            <div class="mt-5">
                {{-- تبويبات ملف العميل الستة بالضبط (M02 S06) — لا تغيّر الموديول النشط --}}
                <x-tabs
                    :label="__('messages.leads.record_tabs_label')"
                    :items="[
                        ['key' => 'overview',    'label' => __('messages.leads.tabs_profile.overview'), 'url' => $tabUrl('overview')],
                        ['key' => 'activity',    'label' => __('messages.leads.tabs_profile.activity'), 'url' => $tabUrl('activity')],
                        ['key' => 'inquiries',   'label' => __('messages.leads.tabs_profile.inquiries'), 'count' => $threads->count() ?: null, 'url' => $tabUrl('inquiries')],
                        ['key' => 'visits',      'label' => __('messages.leads.tabs_profile.visits'), 'count' => $lead->visits->count() ?: null, 'url' => $tabUrl('visits')],
                        ['key' => 'tasks',       'label' => __('messages.leads.tabs_profile.tasks'), 'count' => $tasksCount, 'url' => $tabUrl('tasks')],
                        ['key' => 'application', 'label' => __('messages.leads.tabs_profile.application'), 'url' => $tabUrl('application')],
                    ]"
                    :active="$tab"
                />
            </div>
        </div>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8 space-y-6">
        {{-- Phase 2: قاعدة عمل رُفضت (تعارض/تحقق) — تبقى ظاهرة في الشاشة نفسها --}}
        <x-error-summary bag="m02" :title="__('m02.errors.title')" :hint="__('m02.errors.hint')" />

        @php
            $rows = [
                __('messages.leads.export_cols.child') => $lead->full_name,
                __('messages.leads.field_phone') => $lead->phone,
                __('messages.leads.field_email') => $lead->email,
                __('messages.leads.field_birth_date') => $lead->birth_date?->format('Y-m-d'),
                __('messages.leads.field_stage') => $lead->grade,
                __('messages.leads.filter_branch') => $lead->branch?->name,
                __('messages.leads.filter_year') => $lead->academicYear?->name,
                __('messages.leads.file.f_source') => __('messages.leads.channels.' . $lead->source),
                __('messages.leads.field_guardian') => $lead->guardian_name,
                __('messages.leads.field_guardian_relation') => $lead->guardian_relation,
                __('messages.leads.next_follow_up') => $lead->next_follow_up_at?->format('Y-m-d'),
                __('messages.leads.assigned_to') => $lead->assignee?->name,
            ];
        @endphp

        @if ($tab === 'overview')
            {{-- ص 7: نظرة عامة — ثلاث بطاقات (ولي الأمر · الطفل · الاهتمام) بتعديل لكل منها، وعمود: الإجراء التالي · الإسناد · ملخص الرحلة · ملاحظات داخلية --}}
            @php
                $ns = __('m02.list.not_set');
                $val = fn ($v) => filled($v) ? e($v) : '<span class="text-muted">'.e($ns).'</span>';
                $editBtn = fn (string $section) => $canRecord
                    ? '<button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch(\'sf-edit-section\', \''.$section.'\')"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 20h4L18.5 9.5a2.1 2.1 0 0 0-4-4L4 16v4z"/></svg>'.e(__('m01m02.file.edit')).'</button>'
                    : '';
                $openThreads = $threads->where('processing_status', '!=', 'closed')->count();
                $lastThreadAt = $threads->map(fn ($t) => \App\Services\InquiryService::waiting($t)['last_at'])->filter()->max();
                $pastVisits = $lead->visits->where('status', '!=', 'scheduled')->count();
                $upcomingCount = $lead->visits->where('status', 'scheduled')->filter(fn ($v) => $v->scheduled_at?->isFuture())->count();
                $doneTasks = $lead->tasks->where('status', 'done')->count();
                $overdueTasks = $activeTasks->filter(fn ($t) => $t->due_at?->isPast())->count();
                $latestApp = $lead->applications->sortByDesc('id')->first();
                $firstApp = $lead->applications->sortBy('id')->first();
                $blockedAll = $denied->merge(collect([
                    __('m02.file.actions.close') => $lead->isClosed() ? null : $closeWhy,
                    __('messages.leads.file.create_task') => $taskWhy,
                ])->filter()->map(fn ($why, $label) => $label.': '.$why))->unique();
                $kv = 'flex justify-between gap-4 py-2.5 border-b border-line/70 text-sm';
            @endphp
            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_21rem] gap-5 items-start">
                <div class="space-y-4 min-w-0">
                    @if ($blockedAll->isNotEmpty() || $lead->isClosed())
                        <div class="rounded-2xl border border-line bg-background px-4 py-3 text-xs text-muted leading-relaxed" role="note">
                            @if ($lead->isClosed())
                                <p class="mb-1 text-ink">{{ __('m02.file.close_reason') }}: {{ $lead->close_reason_label }} — {{ $lead->closer?->name ?? '—' }} · <span class="bidi-ltr">{{ $lead->closed_at?->format('Y-m-d H:i') }}</span></p>
                            @endif
                            @if ($blockedAll->isNotEmpty())
                                {{ __('messages.ui.blocked_prefix') }} — {{ $blockedAll->implode(' · ') }}
                            @endif
                        </div>
                    @endif

                    <section class="sf-card p-5" aria-labelledby="sec-guardian">
                        <div class="flex items-center justify-between mb-2"><h2 id="sec-guardian" class="text-lg font-bold font-display">{{ __('m01m02.file.guardian') }}</h2>{!! $editBtn('guardian') !!}</div>
                        <dl>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.name') }}</dt><dd class="font-medium">{!! $val($lead->guardian_name) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.relation') }}</dt><dd class="font-medium">{!! $val($lead->guardian_relation) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.phone') }}</dt><dd class="font-medium"><a href="tel:{{ $lead->phone }}" class="bidi-ltr hover:underline">{{ $lead->phone }}</a></dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.email') }}</dt><dd class="font-medium bidi-ltr">{!! $val($lead->email) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.language') }}</dt><dd class="font-medium">{!! $val($lead->preferred_language) !!}</dd></div>
                        </dl>
                    </section>

                    <section class="sf-card p-5" aria-labelledby="sec-child">
                        <div class="flex items-center justify-between mb-2"><h2 id="sec-child" class="text-lg font-bold font-display">{{ __('m01m02.file.child') }}</h2>{!! $editBtn('child') !!}</div>
                        <dl>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.first_name') }}</dt><dd class="font-medium">{!! $val($lead->first_name) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.last_name') }}</dt><dd class="font-medium">{!! $val($lead->last_name) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.birth_date') }}</dt><dd class="font-medium bidi-ltr">{!! $val($lead->birth_date?->format('Y-m-d')) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.english_name') }}</dt><dd class="font-medium bidi-ltr">{!! $val($lead->english_name) !!}</dd></div>
                        </dl>
                        <p class="mt-3 text-xs text-muted">{{ __('m02.file.unknown_fields') }}</p>
                    </section>

                    <section class="sf-card p-5" aria-labelledby="sec-interest">
                        <div class="flex items-center justify-between mb-2"><h2 id="sec-interest" class="text-lg font-bold font-display">{{ __('m01m02.file.interest') }}</h2>{!! $editBtn('interest') !!}</div>
                        <dl>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.branch') }}</dt><dd class="font-medium">{!! $val($lead->branch?->name) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.grade') }}</dt><dd class="font-medium">{!! $val($lead->grade) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.year') }}</dt><dd class="font-medium bidi-ltr">{!! $val($lead->academicYear?->name) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.interests') }}</dt><dd class="font-medium">{!! $val($lead->interests) !!}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.source') }}</dt><dd class="font-medium">{{ __('messages.leads.channels.' . $lead->source) }} · {{ $lead->campaign?->name ?? __('messages.leads.list.no_campaign') }}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.conversion') }}</dt><dd class="text-end"><span class="font-medium">{{ __('m01m02.file.conversion_none') }}</span><span class="block text-xs text-muted">{{ __('m01m02.file.conversion_hint') }}</span></dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.f.entered') }}</dt><dd class="font-medium">{{ $lead->created_at?->translatedFormat('j F Y') }}</dd></div>
                        </dl>
                    </section>
                </div>

                <div class="space-y-4">
                    <section class="sf-card p-5" aria-labelledby="side-next">
                        <h2 id="side-next" class="text-base font-bold font-display">{{ __('messages.leads.file.f_next') }}</h2>
                        <div class="mt-3 rounded-xl bg-background px-4 py-3">
                            <p class="text-sm font-semibold {{ $nextAction['overdue'] ? 'text-red-700' : '' }}">{{ $nextAction['label'] }}</p>
                            @if ($activeTasks->isNotEmpty())
                                <p class="mt-1 text-xs text-muted">{{ __('m01m02.file.next_from_tasks', ['name' => $lead->assignee?->name ?? '—']) }}</p>
                            @endif
                        </div>
                        <a href="{{ $tabUrl('tasks') }}" class="sf-btn sf-btn-secondary w-full mt-3">{{ __('messages.leads.tabs_profile.tasks') }}</a>
                    </section>

                    <section class="sf-card p-5" aria-labelledby="side-assign">
                        <h2 id="side-assign" class="text-base font-bold font-display">{{ __('m02.file.assignment') }}</h2>
                        <dl class="mt-2">
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('messages.leads.file.f_assignee') }}</dt><dd class="font-semibold">{{ $lead->assignee?->name ?? __('messages.leads.file.unassigned') }}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.team') }}</dt><dd class="font-semibold" title="{{ __('m01m02.file.team_why') }}">{{ __('m01m02.file.team_pending') }}</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.assigned_at') }}</dt>
                                <dd class="font-semibold">@if ($assignedAt['at']){{ $assignedAt['with_creation'] ? __('m01m02.file.with_creation') . ' · ' : '' }}{{ $assignedAt['at']->translatedFormat('j F Y') }}@else — @endif</dd></div>
                        </dl>
                    </section>

                    <section class="sf-card p-5" aria-labelledby="side-journey">
                        <h2 id="side-journey" class="text-base font-bold font-display">{{ __('m02.file.journey') }}</h2>
                        <dl class="mt-2">
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('messages.leads.tabs_profile.inquiries') }}</dt>
                                <dd class="text-end"><a href="{{ $tabUrl('inquiries') }}" class="font-semibold text-primary-700 hover:underline">{{ trans_choice('m01m02.units.inquiries', $threads->count(), ['count' => $threads->count()]) }} ({{ __('m01m02.file.open_count', ['count' => $openThreads]) }})@if ($lastThreadAt) · {{ __('m01m02.file.last_at', ['when' => $lastThreadAt->diffForHumans()]) }}@endif</a></dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.calls_messages') }}</dt>
                                <dd class="text-end"><a href="{{ $tabUrl('activity') }}" class="font-semibold text-primary-700 hover:underline">{{ $calls->isEmpty() ? __('m01m02.file.no_calls') : trans_choice('m01m02.calls.count', $calls->count(), ['count' => $calls->count()]) }}</a></dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('messages.leads.tabs_profile.visits') }}</dt>
                                <dd class="text-end"><a href="{{ $tabUrl('visits') }}" class="font-semibold text-primary-700 hover:underline">{{ __('m02.file.journey_visits', ['upcoming' => $upcomingCount, 'past' => $pastVisits]) }}</a></dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('messages.leads.tabs_profile.tasks') }}</dt>
                                <dd class="text-end"><a href="{{ $tabUrl('tasks') }}" class="font-semibold text-primary-700 hover:underline">{{ __('m02.file.journey_tasks', ['open' => $activeTasks->count(), 'done' => $doneTasks, 'overdue' => $overdueTasks]) }}</a></dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('messages.leads.tabs_profile.application') }}</dt>
                                <dd class="text-end font-semibold">@if ($latestApp)<span class="bidi-ltr">{{ $latestApp->reference }}</span> · {{ $latestApp->status_label }}@else{{ __('m02.file.no_application') }}@endif</dd></div>
                            <div class="{{ $kv }}"><dt class="text-muted">{{ __('m01m02.file.converted_at') }}</dt><dd class="font-semibold">{{ $firstApp?->created_at?->translatedFormat('j F Y') ?? '—' }}</dd></div>
                        </dl>
                        <div class="mt-3 space-y-2">
                            @if ($latestApp && \App\Services\PermissionScopeService::can(auth()->user(), 'M04', 'screen'))
                                <a href="{{ route('applications.show', $latestApp) }}" class="sf-btn sf-btn-secondary w-full">{{ __('m01m02.file.open_app', ['ref' => $latestApp->reference]) }}</a>
                            @else
                                <x-action-button variant="secondary" class="w-full" :disabled="true" :reason="$latestApp ? __('messages.ui.permission_required', ['permission' => 'm04.screen']) : __('m01m02.file.no_app_why')" reason-display="hidden">{{ $latestApp ? __('m01m02.file.open_app', ['ref' => $latestApp->reference]) : __('m01m02.file.no_app_yet') }}</x-action-button>
                            @endif
                            <a href="{{ $tabUrl('application') }}" class="sf-btn sf-btn-secondary w-full">{{ __('m01m02.file.application_tab') }}</a>
                        </div>
                        <p class="mt-3 text-xs text-muted leading-relaxed">{!! __('m01m02.file.start_note') !!}</p>
                    </section>

                    <section class="sf-card p-5" aria-labelledby="side-notes">
                        <div class="flex items-baseline justify-between">
                            <h2 id="side-notes" class="text-base font-bold font-display">{{ __('m02.file.notes') }}</h2>
                            <span class="text-xs text-muted">{{ trans_choice('m01m02.file.notes_count', $lead->internalNotes->count(), ['count' => $lead->internalNotes->count()]) }}</span>
                        </div>
                        @if ($lead->internalNotes->isEmpty() && blank($lead->notes))
                            <p class="mt-3 text-xs text-muted">{{ __('m02.file.notes_empty') }}</p>
                        @endif
                        <ul class="mt-3 space-y-3">
                            @foreach ($lead->internalNotes as $note)
                                <li class="rounded-xl border border-line px-3 py-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="sf-badge badge-amber">{{ __('m01m02.file.internal_badge') }}</span>
                                        <span class="text-xs text-muted">{{ $note->created_at?->isToday() ? __('m02.overview.today_at', ['time' => $note->created_at->format('H:i')]) : ($note->created_at?->isYesterday() ? __('m02.overview.yesterday_at', ['time' => $note->created_at->format('H:i')]) : $note->created_at?->format('Y-m-d H:i')) }}</span>
                                    </div>
                                    <p class="mt-2 text-sm whitespace-pre-wrap">{{ $note->body }}</p>
                                    <p class="mt-1 text-xs text-muted">{{ $note->author?->name ?? '—' }}</p>
                                </li>
                            @endforeach
                            @if (filled($lead->notes))
                                <li class="rounded-xl border border-dashed border-line px-3 py-2.5">
                                    <p class="text-[11px] font-semibold text-muted">{{ __('m02.file.legacy_note') }}</p>
                                    <p class="text-sm whitespace-pre-wrap">{{ $lead->notes }}</p>
                                </li>
                            @endif
                        </ul>
                        {{-- fx-leads (ص 7): «إضافة ملاحظة» بعرض البطاقة كما في التصميم --}}
                        <div class="mt-3 [&>span]:flex [&>span]:w-full [&_button]:w-full">
                            <x-action-button variant="secondary" :disabled="! $canRecord" :reason="$canRecord ? null : __('m02.inquiry.reasons.no_permission')" reason-display="hidden"
                                x-data x-on:click="$dispatch('sf-open-note')">{{ __('messages.leads.file.add_note') }}</x-action-button>
                        </div>
                    </section>
                </div>
            </div>

        @elseif ($tab === 'activity')
            {{-- ص 8: النشاط — أحداث حقيقية (تدقيق + رسائل + مكالمات + ملاحظات) مجمّعة باليوم، ومرشحات فعلية --}}
            @php
                $aq = request()->except(['page']);
                $aUrl = fn (string $key, $value) => route('leads.show', array_filter(array_merge($aq, ['opportunity' => $lead->id, 'tab' => 'activity', $key => $value]), fn ($v) => $v !== null && $v !== ''));
                $dayLabel = fn ($at) => $at->isToday() ? __('m01m02.activity.today') : ($at->isYesterday() ? __('m01m02.activity.yesterday') : ($at->gt(now()->subDays(7)) && $at->lt(now()->startOfDay()) ? __('m01m02.activity.days_ago', ['count' => (int) abs($at->copy()->startOfDay()->diffInDays(now()->startOfDay()))]) : $at->translatedFormat('j F Y')));
                $groups = collect($events)->groupBy(fn ($e) => $e['at']->format('Y-m-d'));
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.leads.list.filters_label') }}">
                    @include('leads._filter_pill', ['key' => 'type', 'label' => __('m01m02.activity.f_type'), 'current' => $activityFilters['type'], 'url' => $aUrl,
                        'options' => collect(\App\Support\M01M02\LeadFile::ACTIVITY_TYPES)->mapWithKeys(fn ($t) => [$t => __('m01m02.activity.types.'.$t)])->all()])
                    @include('leads._filter_pill', ['key' => 'period', 'label' => __('m01m02.activity.f_period'), 'current' => $activityFilters['period'], 'url' => $aUrl,
                        'options' => \App\Support\M01M02\Periods::options()])
                    @include('leads._filter_pill', ['key' => 'actor', 'label' => __('m01m02.activity.f_actor'), 'current' => $activityFilters['actor'], 'url' => $aUrl,
                        'options' => $activityActors])
                </div>
                <div class="flex gap-2">
                    <x-action-button variant="secondary" :disabled="$callWhy !== null" :reason="$callWhy" reason-display="hidden" x-data x-on:click="$dispatch('sf-open-call')">{{ __('m01m02.calls.log') }}</x-action-button>
                    <x-action-button variant="secondary" :disabled="! $canRecord" :reason="$canRecord ? null : __('m02.inquiry.reasons.no_permission')" reason-display="hidden" x-data x-on:click="$dispatch('sf-open-note')">{{ __('messages.leads.file.add_note') }}</x-action-button>
                </div>
            </div>
            <p class="text-xs text-muted">{{ __('m01m02.activity.filters_note', ['shown' => count($events), 'total' => $allEventsCount]) }}</p>

            <section class="sf-card overflow-hidden" aria-label="{{ __('messages.leads.tabs_profile.activity') }}">
                @forelse ($groups as $day => $items)
                    <h3 class="px-5 pt-4 pb-2 text-xs font-semibold text-muted border-b border-line">{{ $dayLabel($items->first()['at']) }}</h3>
                    <ul>
                        @foreach ($items as $event)
                            <li class="flex items-start justify-between gap-4 px-5 py-3.5 border-b border-line/70">
                                <div class="flex items-start gap-3 min-w-0">
                                    <x-icon :name="$event['icon'] ?? 'refresh'" class="w-4 h-4 mt-0.5 text-muted shrink-0" />
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium">
                                            {{ $event['title'] }}
                                            @if (! empty($event['internal']))<span class="sf-badge badge-amber ms-1">{{ __('m01m02.file.internal_short') }}</span>@endif
                                        </p>
                                        @if (! empty($event['preview']))<p class="mt-0.5 text-xs text-muted line-clamp-2 max-w-2xl">{{ $event['preview'] }}</p>@endif
                                        <p class="mt-0.5 text-xs text-muted">
                                            @if (! empty($event['sub'])){{ $event['sub'] }}@else<span class="bidi-ltr">{{ $event['at']->format('H:i') }}</span>@if (! empty($event['by'])) · {{ $event['by'] }}@endif @if (! empty($event['meta'])) · {{ $event['meta'] }}@endif @endif
                                        </p>
                                    </div>
                                </div>
                                @if (! empty($event['link']))
                                    <a href="{{ $tabUrl($event['link']) }}" class="shrink-0 text-xs text-primary-700 underline underline-offset-2">{{ __('m01m02.activity.open_'.$event['link']) }} ←</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @empty
                    <x-state-empty icon="activity" :hint="$allEventsCount ? __('m01m02.activity.no_match') : __('messages.leads.activity_empty_hint')" />
                @endforelse
                <p class="px-5 py-3 text-xs text-muted">{{ __('fx_leads.activity.entry_note') }}</p>
            </section>

        @elseif ($tab === 'inquiries')
            {{-- ص 11: استفسارات الفرصة — كل محادثة بحالتها وانتظارها ومسؤول الرد وإجراءاتها؛ الإغلاق لا يحذفها --}}
            @php
                $iq = request()->except(['page']);
                $iUrl = fn (string $key, $value) => route('leads.show', array_filter(array_merge($iq, ['opportunity' => $lead->id, 'tab' => 'inquiries', $key => $value]), fn ($v) => $v !== null && $v !== ''));
                $fStatus = in_array(request('istatus'), array_keys(config('schoolfinder.opportunity.inquiry_processing_statuses', [])), true) ? request('istatus') : null;
                $fChannel = in_array(request('ichannel'), (array) config('schoolfinder.opportunity.channels', []), true) ? request('ichannel') : null;
                $shownThreads = $threads->when($fStatus, fn ($c) => $c->where('processing_status', $fStatus))->when($fChannel, fn ($c) => $c->where('channel', $fChannel))->values();
            @endphp
            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.leads.list.filters_label') }}">
                @include('leads._filter_pill', ['key' => 'istatus', 'label' => __('m01m02.file.f_status'), 'current' => $fStatus, 'url' => $iUrl,
                    'options' => collect(config('schoolfinder.opportunity.inquiry_processing_statuses', []))->mapWithKeys(fn ($v, $k) => [$k => __('m02.inquiry.processing.'.$k)])->all()])
                @include('leads._filter_pill', ['key' => 'ichannel', 'label' => __('m02.inquiries.cols.channel'), 'current' => $fChannel, 'url' => $iUrl,
                    'options' => collect(config('schoolfinder.opportunity.channels'))->mapWithKeys(fn ($c) => [$c => __('messages.leads.channels.'.$c)])->all()])
                <a href="{{ route('leads.index', ['tab' => 'inquiries']) }}" class="ms-auto text-xs text-primary-700">{{ __('m02.file.all_inquiries') }} ←</a>
                <span class="text-xs text-muted">{{ trans_choice('m01m02.units.inquiries', $shownThreads->count(), ['count' => $shownThreads->count()]) }}</span>
            </div>
            <div class="space-y-5">
                <x-card>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-semibold font-display">{{ trans_choice('fx_leads.units.conversations', $threads->count(), ['count' => $threads->count()]) }}</h3>
                        </div>
                        @if ($canRecord)
                            <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-open-compose')">
                                <x-icon name="send" class="w-4 h-4" />
                                {{ __('messages.leads.compose') }}
                            </button>
                        @endif
                    </div>

                    <div class="mt-5 space-y-5">
                        @forelse ($shownThreads as $root)
                            @php $w = \App\Services\InquiryService::waiting($root); @endphp
                            <article class="rounded-xl border border-line p-4" aria-labelledby="thread-{{ $root->id }}" x-data="{ open: {{ $loop->first ? 'true' : 'false' }} }">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <h4 id="thread-{{ $root->id }}" class="text-sm font-semibold">{{ $root->topic ?: \Illuminate\Support\Str::limit($root->content, 70) }}</h4>
                                        <p class="text-[11px] text-muted">
                                            {{ $root->channel_label }} · {{ __('m02.file.last_message', ['when' => $w['last_at']?->diffForHumans() ?? '—']) }}
                                            @if ($w['last_direction']) — {{ __('messages.leads.direction_'.$w['last_direction']) }}@endif
                                            · {{ $root->assignee?->name ?? __('messages.leads.list.unassigned') }}
                                        </p>
                                    </div>
                                    <div class="flex flex-wrap gap-1.5">
                                        <x-status-badge :label="$root->processing_status_label" :tone="config('schoolfinder.opportunity.inquiry_processing_statuses.'.$root->processing_status.'.color', 'gray')" />
                                        @if ($w['waiting'])<span class="sf-badge {{ $w['waiting'] === 'us' ? 'badge-amber' : 'badge-blue' }}">{{ __('m02.inquiry.waiting.'.$w['waiting']) }}</span>@endif
                                        @if ($w['delivery_failed'])<span class="sf-badge badge-red">{{ __('m02.inquiry.delivery_failed') }}</span>@endif
                                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = !open" :aria-expanded="open.toString()" aria-controls="thread-body-{{ $root->id }}"
                                                x-text="open ? @js(__('m01m02.file.collapse')) : @js(__('m01m02.file.expand'))">{{ __('m01m02.file.collapse') }}</button>
                                    </div>
                                </div>
                                <div id="thread-body-{{ $root->id }}" x-show="open">
                                <ol class="mt-3 space-y-2">
                                    @foreach (\App\Services\InquiryService::threadMessages($root) as $m)
                                        <li class="rounded-lg px-3 py-2 text-sm {{ $m->direction === 'out' ? 'bg-primary-50 me-auto max-w-[80%] rounded-2xl' : 'bg-white border border-line ms-auto max-w-[80%] rounded-2xl' }}">
                                            <p class="whitespace-pre-wrap">{{ $m->content }}</p>
                                            <p class="mt-1 text-[11px] text-muted">
                                                {{ $m->direction === 'out' ? ($m->sender?->name ?? '—') : __('m02.file.guardian') }} · <span dir="auto">{{ \App\Support\M01M02\LeadFile::when($m->sent_at ?? $m->created_at) }}</span>
                                                · <span class="{{ $m->status === 'failed' ? 'text-red-700 font-semibold' : '' }}">{{ $m->status_label }}</span>
                                            </p>
                                        </li>
                                    @endforeach
                                </ol>
                                <div class="mt-4">
                                    @include('leads._inquiry_actions', ['root' => $root, 'canRecord' => $canRecord, 'team' => $team, 'layout' => 'file',
                                        'followUp' => ['why' => $taskWhy, 'title' => __('m02.file.follow_up_task_title', ['topic' => \Illuminate\Support\Str::limit($root->topic ?: $root->content, 40)])]])
                                </div>
                                </div>
                            </article>
                        @empty
                            <x-state-empty icon="inbox" :hint="__('messages.leads.no_data_hint')" />
                        @endforelse

                        @if ($looseMessages->isNotEmpty())
                            <section aria-labelledby="loose-msgs">
                                <h4 id="loose-msgs" class="text-xs font-semibold text-muted">{{ __('m02.file.loose_messages') }}</h4>
                                <p class="text-[11px] text-muted">{{ __('m02.inquiries.legacy_note') }}</p>
                                <ul class="mt-2 space-y-2">
                                    @foreach ($looseMessages as $m)
                                        <li class="rounded-lg border border-dashed border-line px-3 py-2 text-sm">
                                            <p class="whitespace-pre-wrap">{{ $m->content }}</p>
                                            <p class="mt-1 text-[11px] text-muted">{{ __('messages.leads.direction_'.$m->direction) }} · {{ $m->channel_label }} · <span dir="auto">{{ \App\Support\M01M02\LeadFile::when($m->sent_at ?? $m->created_at) }}</span> · {{ $m->status_label }}</p>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif
                    </div>
                </x-card>
                <x-card :title="__('m02.file.status_rules')" class="lg:max-w-md">
                    <p class="text-xs text-muted leading-relaxed">{{ __('m02.file.status_rules_text') }}</p>
                </x-card>
            </div>

        @elseif ($tab === 'visits')
            {{-- ص 10: الزيارات — ما يخص الفرصة من الزيارة (الموعد وحالته ونتيجته) وإجراء سريع واحد؛ التشغيل في M03 --}}
            @php
                $pastVisitsList = $lead->visits->reject(fn ($v) => $upcomingVisit && $v->id === $upcomingVisit->id)->sortByDesc('scheduled_at')->values();
                $bookWhy = ! \App\Services\PermissionScopeService::can(auth()->user(), 'M03', 'record')
                    ? __('messages.ui.permission_required', ['permission' => 'm03.record'])
                    : ($upcomingVisit ? __('m01m02.visits.has_upcoming', ['when' => $upcomingVisit->scheduled_at->translatedFormat('j F H:i')]) : ($lead->isClosed() ? __('m02.reasons.closed') : null));
                $whenLabel = fn ($at) => $at->isToday() ? __('m02.overview.today_at', ['time' => $at->format('H:i')]) : ($at->isTomorrow() ? __('m02.overview.tomorrow_at', ['time' => $at->format('H:i')]) : $at->translatedFormat('j F H:i'));
            @endphp
            <div>
                <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_21rem] gap-5 items-start">
                    <div class="space-y-4 min-w-0">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <p class="text-sm text-muted max-w-2xl">
                                {{ __('m01m02.visits.summary', ['upcoming' => $upcomingVisit ? __('m01m02.visits.one_upcoming') : __('m01m02.visits.no_upcoming'), 'past' => $pastVisitsList->isEmpty() ? __('m01m02.visits.no_past') : trans_choice('m01m02.visits.past_count', $pastVisitsList->count(), ['count' => $pastVisitsList->count()])]) }}
                                @if ($bookWhy && $upcomingVisit) {{ __('m01m02.visits.second_blocked') }} @endif
                            </p>
                            @if ($bookWhy === null)
                                <button type="button" x-data @click="$dispatch('sf-open-visit')" class="sf-btn sf-btn-secondary sf-btn-sm"><x-icon name="plus" class="w-4 h-4" />{{ __('m01m02.visits.book') }}</button>
                            @else
                                <x-action-button variant="secondary" size="sm" icon="plus" :disabled="true" :reason="$bookWhy" reason-display="hidden">{{ __('m01m02.visits.book') }}</x-action-button>
                            @endif
                        </div>

                        @if ($upcomingVisit)
                            <section class="rounded-2xl border border-line bg-white p-5" aria-labelledby="up-visit">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <h3 id="up-visit" class="text-lg font-bold font-display">{{ $upcomingVisit->type_label }} — {{ $whenLabel($upcomingVisit->scheduled_at) }}</h3>
                                            <span class="sf-badge badge-{{ $upcomingVisit->display_color }}">{{ $upcomingVisit->display_status_label }}</span>
                                        </div>
                                        <p class="mt-1 text-sm text-muted">{{ $upcomingVisit->branch?->name ?? $lead->branch?->name }}@if ($upcomingVisit->responsible) · {{ __('m01m02.visits.coordinator', ['name' => $upcomingVisit->responsible->name]) }}@endif · {{ __('m01m02.visits.duration', ['count' => $upcomingVisit->duration_minutes]) }}@if ($upcomingVisit->location) · {{ $upcomingVisit->location }}@endif</p>
                                    </div>
                                    <a href="{{ route('visits.index', ['tab' => 'calendar', 'view' => 'day', 'date' => $upcomingVisit->scheduled_at->format('Y-m-d')]) }}" class="sf-btn sf-btn-primary">{{ __('m01m02.visits.open_in_m03') }}</a>
                                </div>
                                <div class="mt-4 flex justify-between border-t border-line pt-3 text-sm"><span class="text-muted">{{ __('m01m02.visits.result') }}</span><span>{{ __('m01m02.visits.not_recorded') }}</span></div>
                                <p class="mt-3 rounded-xl bg-[#F5F3EE] px-4 py-3 text-xs text-muted leading-relaxed">{!! __('m01m02.visits.scope_note') !!}</p>
                            </section>
                        @endif

                        <section class="rounded-2xl border border-line bg-white p-5" aria-labelledby="past-visits">
                            <h3 id="past-visits" class="text-lg font-bold font-display">{{ __('m01m02.visits.past_title') }}</h3>
                            @forelse ($pastVisitsList as $visit)
                                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-background px-4 py-3">
                                    <div>
                                        <div class="text-sm font-semibold">{{ $visit->type_label }} — {{ \App\Support\M01M02\LeadFile::when($visit->scheduled_at) }}</div>
                                        <div class="text-xs text-muted">{{ $visit->location ?: '—' }}@if ($visit->responsible) · {{ $visit->responsible->name }}@endif @if ($visit->result && $visit->result !== 'pending') · {{ \App\Services\VisitService::resultLabel($visit->result) }}@endif</div>
                                    </div>
                                    <span class="sf-badge badge-{{ $visit->display_color }}">{{ $visit->display_status_label }}</span>
                                </div>
                            @empty
                                <p class="mt-6 mb-4 text-center text-sm text-muted">{{ __('m01m02.visits.no_past_body') }}</p>
                            @endforelse
                        </section>
                        <p class="text-[11px] text-muted">{{ __('m02.file.visits_hint') }}</p>
                    </div>
                    <section class="sf-card p-5" aria-labelledby="visit-states">
                        <h3 id="visit-states" class="text-base font-bold font-display">{{ __('m01m02.visits.states_title') }}</h3>
                        <p class="mt-2 text-xs text-muted leading-relaxed">{{ __('m01m02.visits.states_body') }}</p>
                    </section>
                </div>

                {{-- جدولة زيارة (M03) --}}
                <div x-data="{ open: false }" x-on:sf-open-visit.window="open = true" x-cloak>
                    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.visits.schedule') }}">
                            <form method="POST" action="{{ route('visits.store') }}" class="p-5">
                                @csrf
                                <input type="hidden" name="opportunity_id" value="{{ $lead->id }}">
                                <div class="flex items-center justify-between mb-4">
                                    <div>
                                        <h2 class="text-sm font-semibold font-display">{{ __('messages.visits.schedule') }}</h2>
                                        <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.visits.schedule_hint') }}</p>
                                    </div>
                                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                                        <x-icon name="x" class="w-5 h-5" />
                                    </button>
                                </div>
                                @if ($errors->has('visit_form'))
                                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700">{{ $errors->first('visit_form') }}</div>
                                @endif
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <x-input-label :value="__('messages.visits.field_time')" />
                                        <x-text-input type="datetime-local" name="scheduled_at" required value="{{ old('scheduled_at') }}" />
                                        <x-input-error :messages="$errors->get('scheduled_at')" class="mt-1" />
                                    </div>
                                    <div>
                                        <x-input-label :value="__('messages.visits.field_duration')" />
                                        <x-text-input type="number" name="duration_minutes" min="5" max="480"
                                            value="{{ old('duration_minutes', config('schoolfinder.admissions.visit_duration_minutes', 45)) }}" />
                                        <x-input-error :messages="$errors->get('duration_minutes')" class="mt-1" />
                                    </div>
                                    <div>
                                        <label for="lead-visit-type" class="sf-field-label !text-xs">{{ __('messages.visits.book.type') }}</label>
                                        <select id="lead-visit-type" name="type" class="sf-input">
                                            @foreach (\App\Services\VisitService::types() as $vtype)
                                                <option value="{{ $vtype }}" @selected(old('type', 'school_visit') === $vtype)>{{ __('messages.visits.types.' . $vtype) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <x-input-label :value="__('messages.visits.field_location')" />
                                        <x-text-input type="text" name="location" value="{{ old('location') }}" placeholder="المبنى/القاعة" />
                                    </div>
                                    <div>
                                        <x-input-label :value="__('messages.visits.field_responsible')" />
                                        <select name="responsible_id" class="sf-input">
                                            <option value="">—</option>
                                            @foreach ($team as $member)
                                                <option value="{{ $member->id }}" @selected(old('responsible_id') == $member->id)>{{ $member->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div>
                                    <x-input-label :value="__('messages.visits.field_notes')" />
                                    <x-text-input type="text" name="notes" value="{{ old('notes') }}" />
                                </div>
                                <div class="flex justify-end gap-2 mt-4">
                                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('messages.visits.schedule') }}</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

        @elseif ($tab === 'tasks')
            {{-- ص 13: مهام الفرصة — كيان مهام حقيقي؛ الإتمام بنتيجة مكتوبة، ولا يغلقها إرسال الطلب تلقائيًا --}}
            @php
                $tq = request()->except(['page']);
                $tUrl = fn (string $key, $value) => route('leads.show', array_filter(array_merge($tq, ['opportunity' => $lead->id, 'tab' => 'tasks', $key => $value]), fn ($v) => $v !== null && $v !== ''));
                $fTStatus = in_array(request('tstatus'), ['open', 'in_progress', 'done', 'cancelled'], true) ? request('tstatus') : null;
                $fTOwner = request()->filled('towner') ? (int) request('towner') : null;
                $fLate = request()->boolean('late');
                $shownTasks = $lead->tasks
                    ->when($fTStatus, fn ($c) => $c->where('status', $fTStatus))
                    ->when($fTOwner, fn ($c) => $c->where('assigned_to', $fTOwner))
                    ->when($fLate, fn ($c) => $c->filter(fn ($t) => \App\Services\TaskService::isActiveStatus($t->status) && $t->due_at?->isPast()))
                    ->values();
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.leads.list.filters_label') }}">
                    @include('leads._filter_pill', ['key' => 'tstatus', 'label' => __('m01m02.file.f_status'), 'current' => $fTStatus, 'url' => $tUrl,
                        'options' => collect(['open', 'in_progress', 'done', 'cancelled'])->mapWithKeys(fn ($st) => [$st => __('m02.task.statuses.'.$st)])->all()])
                    @include('leads._filter_pill', ['key' => 'towner', 'label' => __('m02.tasks.cols.assignee'), 'current' => $fTOwner, 'url' => $tUrl,
                        'options' => $lead->tasks->pluck('assignee.name', 'assigned_to')->filter()->all()])
                    <a href="{{ $tUrl('late', $fLate ? null : 1) }}" class="sf-filter-pill {{ $fLate ? 'is-set' : '' }}" aria-pressed="{{ $fLate ? 'true' : 'false' }}">{{ __('m01m02.file.late_only') }}</a>
                </div>
                @if ($taskWhy === null)
                    <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-open-task')"><x-icon name="plus" class="w-4 h-4" />{{ __('messages.leads.file.create_task') }}</button>
                @else
                    <x-action-button icon="plus" :disabled="true" :reason="$taskWhy">{{ __('messages.leads.file.create_task') }}</x-action-button>
                @endif
            </div>
            <div class="space-y-5">
                <x-card>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-sm font-semibold font-display">{{ __('m02.file.tasks_title', ['count' => $shownTasks->count()]) }}</h2>
                    </div>
                    @if ($shownTasks->isEmpty())
                        <x-state-empty icon="list-check" :hint="__('messages.leads.file.tasks_none')" />
                    @else
                        <div class="mt-4 overflow-x-auto">
                            <table class="sf-table w-full text-sm min-w-[40rem]">
                                <thead>
                                    <tr>
                                        @foreach (['task', 'assignee', 'due', 'status', 'result'] as $col)
                                            <th class="text-right">{{ __('m02.tasks.cols.'.$col) }}</th>
                                        @endforeach
                                        <th><span class="sr-only">{{ __('fx_leads.task.actions_col') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {{-- fx-leads (ص 11): صفٌّ واحد لكل مهمة بزر «فتح»؛ إجراءات المهمة داخل حوارها --}}
                                    @foreach ($shownTasks as $task)
                                        @php $bucket = \App\Services\TaskService::bucket($task, null, $weekStart); $task->setRelation('opportunity', $lead); @endphp
                                        <tr>
                                            <td class="font-semibold">{{ $task->title }}</td>
                                            <td>{{ $task->assignee?->name ?? '—' }}</td>
                                            <td @if ($task->due_at) title="{{ $task->due_at->format('Y-m-d H:i') }}" @endif>
                                                @if ($bucket === 'overdue')
                                                    <span class="sf-badge badge-red">{{ __('m02.task.buckets.overdue') }}</span>
                                                @elseif ($bucket)
                                                    {{ __('m02.task.buckets.'.$bucket) }}
                                                @else — @endif
                                            </td>
                                            <td><x-status-badge :label="$task->status_label" :tone="$task->status_color" /></td>
                                            <td class="text-xs text-muted max-w-[14rem]">{{ $task->result ?? ($task->cancel_reason ? __('m02.tasks.cancelled_because', ['reason' => $task->cancel_reason]) : '—') }}</td>
                                            <td class="text-end">
                                                <div x-data="{ open: false }" class="inline-block">
                                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = true" aria-haspopup="dialog"
                                                            aria-label="{{ __('fx_leads.task.open_aria', ['title' => $task->title]) }}">{{ __('fx_leads.task.open') }}</button>
                                                    <template x-teleport="body">
                                                        <div x-show="open" x-cloak class="sf-modal-backdrop" @keydown.escape.window="open = false">
                                                            <div class="sf-modal-panel max-w-lg text-start" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="task-dlg-{{ $task->id }}">
                                                                <div class="p-5 space-y-4">
                                                                    <div class="flex items-start justify-between gap-3">
                                                                        <div>
                                                                            <p class="text-[11px] text-muted">{{ __('fx_leads.task.details') }}</p>
                                                                            <h2 id="task-dlg-{{ $task->id }}" class="text-base font-semibold font-display">{{ $task->title }}</h2>
                                                                        </div>
                                                                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                                                                    </div>
                                                                    <dl class="divide-y divide-line text-sm">
                                                                        <div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted">{{ __('m02.tasks.cols.status') }}</dt><dd><x-status-badge :label="$task->status_label" :tone="$task->status_color" /></dd></div>
                                                                        <div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted">{{ __('m02.tasks.cols.assignee') }}</dt><dd>{{ $task->assignee?->name ?? '—' }}</dd></div>
                                                                        <div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted">{{ __('fx_leads.task.due_at') }}</dt>
                                                                            <dd class="text-end">{{ \App\Support\M01M02\LeadFile::when($task->due_at) }}
                                                                                @if ($task->postpone_count > 0)<div class="text-[11px] text-muted">{{ __('m02.file.postponed_times', ['count' => $task->postpone_count, 'reason' => $task->postpone_reason]) }}</div>@endif
                                                                            </dd></div>
                                                                        @if ($task->notes)<div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted">{{ __('fx_leads.task.notes') }}</dt><dd class="text-end">{{ $task->notes }}</dd></div>@endif
                                                                        <div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted">{{ __('fx_leads.task.result') }}</dt><dd class="text-end">{{ $task->result ?? ($task->cancel_reason ? __('m02.tasks.cancelled_because', ['reason' => $task->cancel_reason]) : '—') }}</dd></div>
                                                                    </dl>
                                                                    <div>
                                                                        <p class="mb-2 text-[11px] text-muted">{{ __('fx_leads.task.actions_hint') }}</p>
                                                                        @include('leads._task_actions', ['task' => $task, 'canRecord' => $canRecord, 'inline' => true])
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-card>
                <x-card :title="__('m02.file.completion_rule')" class="lg:max-w-md">
                    <p class="text-xs text-muted leading-relaxed">{{ __('m02.file.completion_rule_text') }}</p>
                    @if ($lead->next_follow_up_at)
                        <p class="mt-3 text-[11px] text-muted">{{ __('m02.file.legacy_follow_up', ['date' => $lead->next_follow_up_at->format('Y-m-d')]) }}</p>
                    @endif
                </x-card>
            </div>

        @elseif ($tab === 'application')
            {{--
                T6: التقديم — النموذج الموحد (11 حقلاً) داخل ملف العميل (تصميم M02 S06 · التقديم).
                القواعد: العام مطلوب قبل أول حفظ (والخادم يرفض دونه)، «مطلوب قبل الإرسال» يُفرض عند الإرسال فقط،
                ولا يُنقل المستخدم خارج ملف العميل.
            --}}
            @php
                $src = $draft ?? $lead;
                $v = fn (string $key) => old($key, $src->{$key} instanceof \Carbon\CarbonInterface ? $src->{$key}->format('Y-m-d') : $src->{$key});
                $form = [
                    'branch' => (string) old('branch_id', $src->branch_id ?? ''),
                    'grade' => (string) ($v('grade') ?? ''),
                    'year' => (string) old('academic_year_id', $draft?->academic_year_id ?? ''),
                    'first_name' => (string) ($v('first_name') ?? ''),
                    'last_name' => (string) ($v('last_name') ?? ''),
                    'birth_date' => (string) ($v('birth_date') ?? ''),
                    'english_name' => (string) ($v('english_name') ?? ''),
                    'guardian_name' => (string) ($v('guardian_name') ?? ''),
                    'relation' => (string) old('guardian_relation', $src->guardian_relation ?? ''),
                    'phone' => (string) ($v('phone') ?? ''),
                    'email' => (string) ($v('email') ?? ''),
                ];
                $fromLead = [
                    'branch' => (string) ($lead->branch_id ?? ''),
                    'grade' => (string) ($lead->grade ?? ''),
                    'first_name' => (string) ($lead->first_name ?? ''),
                    'last_name' => (string) ($lead->last_name ?? ''),
                    'birth_date' => (string) ($lead->birth_date?->format('Y-m-d') ?? ''),
                    'english_name' => (string) ($lead->english_name ?? ''),
                    'guardian_name' => (string) ($lead->guardian_name ?? ''),
                    'relation' => (string) ($lead->guardian_relation ?? ''),
                    'phone' => (string) ($lead->phone ?? ''),
                    'email' => (string) ($lead->email ?? ''),
                ];
                $appStatuses = \App\Services\ApplicationService::statuses();
            @endphp

            @if ($otherApplications->isNotEmpty())
                <section class="sf-card p-4" aria-labelledby="sf-existing-apps">
                    <h2 id="sf-existing-apps" class="text-xs font-semibold text-muted mb-3">{{ __('messages.applications.form.existing') }}</h2>
                    <ul class="space-y-2">
                        @foreach ($otherApplications as $app)
                            <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-background px-4 py-2.5">
                                <div class="flex items-center gap-3">
                                    <x-icon name="document" class="w-4 h-4 text-primary-700" />
                                    <span class="bidi-ltr text-sm font-semibold">{{ $app->reference }}</span>
                                    <span class="text-[11px] text-muted">{{ $app->academicYear?->name }}</span>
                                    <span class="sf-badge badge-{{ $appStatuses[$app->status]['color'] ?? 'gray' }}"><span class="sf-dot"></span>{{ __('messages.applications.statuses.' . $app->status) }}</span>
                                </div>
                                <a href="{{ route('applications.show', $app) }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                                    <x-icon name="external" class="w-4 h-4" />{{ __('messages.applications.form.open_application') }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <form method="POST" action="{{ route('leads.application.save', $lead) }}" novalidate
                  x-data="sfLeadApplication(@js($form), @js($fromLead))"
                  class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_21rem] gap-5 items-start">
                @csrf
                {{-- Enter = حفظ مسودة (لا إرسال) --}}
                <button type="submit" name="intent" value="draft" class="sr-only" tabindex="-1" aria-hidden="true"></button>
                @if ($draft)
                    <input type="hidden" name="application_id" value="{{ $draft->id }}">
                @endif

                <section class="sf-card min-w-0" aria-labelledby="sf-app-title">
                    <div class="px-5 pt-5 pb-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 id="sf-app-title" class="text-lg font-bold font-display">
                                {{ $draft ? __('messages.applications.form.title_draft', ['ref' => $draft->reference]) : __('messages.applications.form.title') }}
                            </h2>
                            <span class="sf-pill {{ $draft ? 'badge-teal' : '' }}">{{ $draft ? __('messages.applications.form.draft_chip') : __('messages.applications.form.unsaved') }}</span>
                        </div>
                        <p class="mt-1 text-xs text-muted">{{ __('messages.applications.form.subtitle') }}</p>
                    </div>

                    @if ($errors->any())
                        <div class="mx-5 mb-4 rounded-xl bg-red-100 border border-red-500/30 px-4 py-3 text-sm text-red-700" role="alert">
                            <ul class="list-disc ps-4 space-y-0.5">
                                @foreach ($errors->all() as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- 1 · إعداد الطلب --}}
                    <fieldset class="sf-form-section px-5 py-5">
                        <legend class="contents">
                            <span class="flex items-center gap-2 mb-4">
                                <span class="sf-step-badge" aria-hidden="true">1</span>
                                <span class="text-base font-bold font-display">{{ __('messages.applications.form.s1') }}</span>
                                <span class="text-[11px] text-muted">{{ __('messages.applications.form.s1_hint') }}</span>
                            </span>
                        </legend>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label for="af-branch" class="sf-field-label">{{ __('messages.applications.form.branch') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <select id="af-branch" name="branch_id" x-model="branch" class="sf-input" required @error('branch_id') aria-invalid="true" @enderror>
                                    <option value="">{{ __('messages.applications.form.choose') }}</option>
                                    @foreach ($formBranches as $b)
                                        <option value="{{ $b->id }}" @selected($form['branch'] === (string) $b->id)>{{ $b->name }}</option>
                                    @endforeach
                                </select>
                                <p class="sf-from-lead" x-show="isFromLead('branch')" @if ($form['branch'] === '' || $form['branch'] !== $fromLead['branch']) x-cloak @endif>
                                    <x-icon name="check" class="w-3 h-3" />{{ __('messages.applications.form.from_lead') }}
                                </p>
                            </div>
                            <div>
                                <label for="af-grade" class="sf-field-label">{{ __('messages.applications.form.grade') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <select id="af-grade" name="grade" x-model="grade" class="sf-input" required @error('grade') aria-invalid="true" @enderror>
                                    <option value="">{{ __('messages.applications.form.choose') }}</option>
                                    @foreach ($gradeOptions as $g)
                                        <option value="{{ $g }}" @selected($form['grade'] === (string) $g)>{{ $g }}</option>
                                    @endforeach
                                </select>
                                <p class="sf-from-lead" x-show="isFromLead('grade')" @if ($form['grade'] === '' || $form['grade'] !== $fromLead['grade']) x-cloak @endif>
                                    <x-icon name="check" class="w-3 h-3" />{{ __('messages.applications.form.from_lead') }}
                                </p>
                            </div>
                            <div>
                                <label for="af-year" class="sf-field-label">{{ __('messages.applications.form.year') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                @if ($draft)
                                    {{-- العام يُثبت عند أول حفظ ولا يتغير في المسودة --}}
                                    <input type="hidden" name="academic_year_id" value="{{ $draft->academic_year_id }}">
                                    <select id="af-year" class="sf-input bidi-ltr" disabled>
                                        <option>{{ $draft->academicYear?->name }}</option>
                                    </select>
                                @else
                                    <select id="af-year" name="academic_year_id" x-model="year" required aria-describedby="af-year-note"
                                            class="sf-input bidi-ltr {{ $form['year'] === '' ? 'is-attention' : '' }}" :class="year === '' && 'is-attention'"
                                            @error('academic_year_id') aria-invalid="true" @enderror>
                                        <option value="">{{ __('fx_leads.form.choose_year') }}</option>
                                        @foreach ($years as $year)
                                            <option value="{{ $year->id }}" @selected($form['year'] === (string) $year->id)>{{ $year->name }}</option>
                                        @endforeach
                                    </select>
                                    <p id="af-year-note" class="sf-req-note is-first-save">{{ __('messages.applications.form.before_first_save') }}</p>
                                @endif
                            </div>
                        </div>
                    </fieldset>

                    {{-- 2 · بيانات الطالب --}}
                    <fieldset class="sf-form-section px-5 py-5">
                        <legend class="contents"><span class="flex items-center gap-2 mb-4"><span class="sf-step-badge" aria-hidden="true">2</span><span class="text-base font-bold font-display">{{ __('messages.applications.form.s2') }}</span></span></legend>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label for="af-first" class="sf-field-label">{{ __('messages.applications.form.first_name') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <input id="af-first" name="first_name" type="text" maxlength="60" x-model="first_name" value="{{ $form['first_name'] }}" class="sf-input" required @error('first_name') aria-invalid="true" @enderror>
                                <p class="sf-from-lead" x-show="isFromLead('first_name')" @if ($form['first_name'] === '' || $form['first_name'] !== $fromLead['first_name']) x-cloak @endif>
                                    <x-icon name="check" class="w-3 h-3" />{{ __('messages.applications.form.from_lead') }}
                                </p>
                            </div>
                            <div>
                                <label for="af-last" class="sf-field-label">{{ __('messages.applications.form.last_name') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <input id="af-last" name="last_name" type="text" maxlength="60" x-model="last_name" value="{{ $form['last_name'] }}" class="sf-input"
                                       placeholder="{{ __('messages.applications.form.last_name_placeholder') }}" aria-describedby="af-last-note" @error('last_name') aria-invalid="true" @enderror>
                                <p id="af-last-note" class="sf-req-note">{{ __('messages.applications.form.before_submit') }}</p>
                            </div>
                            <div>
                                <label for="af-birth" class="sf-field-label">{{ __('messages.applications.form.birth_date') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                {{-- fx-leads (ص 5): يوم / شهر / سنة كما في التصميم — لا صيغة المتصفح الأمريكية؛ يُرسَل Y-m-d --}}
                                <input type="hidden" name="birth_date" :value="birth_date" value="{{ $form['birth_date'] }}">
                                <input id="af-birth" type="text" inputmode="numeric" autocomplete="bday" maxlength="10" class="sf-input bidi-ltr text-start" dir="ltr"
                                       placeholder="{{ __('fx_leads.form.dob_placeholder') }}" aria-describedby="af-birth-note" @error('birth_date') aria-invalid="true" @enderror
                                       value="{{ $form['birth_date'] !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $form['birth_date'], $bd) ? $bd[3].'/'.$bd[2].'/'.$bd[1] : $form['birth_date'] }}"
                                       x-data x-init="$el.value = /^(\d{4})-(\d{2})-(\d{2})$/.test(birth_date || '') ? birth_date.split('-').reverse().join('/') : (birth_date || '')"
                                       @input="const m = $el.value.trim().match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/); birth_date = m ? `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}` : $el.value.trim()">
                                <p id="af-birth-note" class="sf-req-note">{{ __('messages.applications.form.before_submit') }}</p>
                            </div>
                            <div>
                                <label for="af-en" class="sf-field-label">{{ __('messages.applications.form.english_name') }} <span class="font-normal text-muted">{{ __('messages.applications.form.optional') }}</span></label>
                                <input id="af-en" name="english_name" type="text" maxlength="80" x-model="english_name" value="{{ $form['english_name'] }}" class="sf-input bidi-ltr text-start" dir="ltr">
                            </div>
                        </div>
                    </fieldset>

                    {{-- 3 · ولي الأمر --}}
                    <fieldset class="sf-form-section px-5 py-5">
                        <legend class="contents"><span class="flex items-center gap-2 mb-4"><span class="sf-step-badge" aria-hidden="true">3</span><span class="text-base font-bold font-display">{{ __('messages.applications.form.s3') }}</span></span></legend>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label for="af-gname" class="sf-field-label">{{ __('messages.applications.form.guardian_name') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <input id="af-gname" name="guardian_name" type="text" maxlength="80" x-model="guardian_name" value="{{ $form['guardian_name'] }}" class="sf-input" required @error('guardian_name') aria-invalid="true" @enderror>
                                <p class="sf-from-lead" x-show="isFromLead('guardian_name')" @if ($form['guardian_name'] === '' || $form['guardian_name'] !== $fromLead['guardian_name']) x-cloak @endif>
                                    <x-icon name="check" class="w-3 h-3" />{{ __('messages.applications.form.from_lead') }}
                                </p>
                            </div>
                            <div>
                                <label for="af-rel" class="sf-field-label">{{ __('messages.applications.form.relation') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <select id="af-rel" name="guardian_relation" x-model="relation" class="sf-input" aria-describedby="af-rel-note" @error('guardian_relation') aria-invalid="true" @enderror>
                                    <option value="">{{ __('messages.applications.form.choose') }}</option>
                                    @foreach ($relations as $rel)
                                        <option value="{{ $rel }}" @selected($form['relation'] === $rel)>{{ $rel }}</option>
                                    @endforeach
                                </select>
                                <p id="af-rel-note" class="sf-req-note">{{ __('messages.applications.form.before_submit') }}</p>
                            </div>
                            <div>
                                <label for="af-phone" class="sf-field-label">{{ __('messages.applications.form.phone') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <input id="af-phone" name="phone" type="tel" maxlength="20" x-model="phone" value="{{ $form['phone'] }}" class="sf-input bidi-ltr text-start" dir="ltr" required @error('phone') aria-invalid="true" @enderror>
                                <p class="sf-from-lead" x-show="isFromLead('phone')" @if ($form['phone'] === '' || $form['phone'] !== $fromLead['phone']) x-cloak @endif>
                                    <x-icon name="check" class="w-3 h-3" />{{ __('messages.applications.form.from_lead') }}
                                </p>
                            </div>
                            <div>
                                <label for="af-email" class="sf-field-label">{{ __('messages.applications.form.email') }} <span class="font-normal text-muted">{{ __('messages.applications.form.optional') }}</span></label>
                                <input id="af-email" name="email" type="email" maxlength="120" x-model="email" value="{{ $form['email'] }}" class="sf-input bidi-ltr text-start" dir="ltr" @error('email') aria-invalid="true" @enderror>
                                <p class="sf-from-lead" x-show="isFromLead('email')" @if ($form['email'] === '' || $form['email'] !== $fromLead['email']) x-cloak @endif>
                                    <x-icon name="check" class="w-3 h-3" />{{ __('messages.applications.form.from_lead') }}
                                </p>
                            </div>
                        </div>
                    </fieldset>

                    {{-- شريط القفل والإجراءات --}}
                    <div class="sf-lock-band {{ $form['year'] === '' ? 'is-locked' : '' }}" :class="{ 'is-locked': !year }">
                        <p class="flex items-center gap-2 text-xs sf-lock-text" x-show="!year" @if ($form['year'] !== '') x-cloak @endif>
                            <x-icon name="lock" class="w-4 h-4 shrink-0" />
                            {{ __('messages.applications.form.lock') }}
                        </p>
                        <span x-show="year" @if ($form['year'] === '') x-cloak @endif></span>
                        <div class="flex flex-wrap items-center gap-2 ms-auto">
                            @if ($draft)
                                <a href="{{ route('applications.show', ['application' => $draft, 'tab' => 'documents']) }}" class="sf-btn sf-btn-secondary">
                                    <x-icon name="upload" class="w-4 h-4" />{{ __('messages.applications.form.upload') }}
                                </a>
                            @else
                                <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('messages.applications.form.upload_after_save') }}">
                                    <x-icon name="upload" class="w-4 h-4" />{{ __('messages.applications.form.upload') }}
                                </button>
                            @endif
                            <button type="submit" name="intent" value="draft" class="sf-btn sf-btn-secondary" :disabled="!year">
                                {{ __('messages.applications.form.save_draft') }}
                            </button>
                            <button type="submit" name="intent" value="submit" class="sf-btn sf-btn-primary" :disabled="!year">
                                {{ __('messages.applications.form.submit') }}
                            </button>
                        </div>
                    </div>
                </section>

                {{-- البطاقات الجانبية --}}
                <aside class="space-y-4" aria-label="{{ __('messages.applications.form.readiness') }}">
                    <section class="sf-card p-4">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-sm font-bold">{{ __('messages.applications.form.readiness') }}</h3>
                            <span class="sf-badge" :class="missing === 0 ? 'badge-green' : 'badge-amber'"
                                  x-text="missing === 0 ? @js(__('messages.applications.form.ready')) : @js(__('messages.applications.form.missing', ['count' => '__N__'])).replace('__N__', missing)"></span>
                        </div>
                        <ul class="mt-2 divide-y divide-line">
                            <template x-for="item in checklist" :key="item.key">
                                <li class="sf-check-item">
                                    <span class="sf-check-dot" :class="item.done && 'is-done'" aria-hidden="true">
                                        <x-icon name="check" class="w-3 h-3" />
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-sm font-medium" x-text="item.label"></div>
                                        <div class="text-[11px] text-muted" x-show="!item.done" x-text="item.hint"></div>
                                    </div>
                                    <span class="sr-only" x-text="item.done ? '✓' : @js(__('messages.applications.form.missing', ['count' => 1]))"></span>
                                </li>
                            </template>
                        </ul>
                    </section>

                    <section class="sf-card p-4">
                        <h3 class="text-sm font-bold">{{ __('messages.applications.form.docs') }}</h3>
                        @if ($draft)
                            <p class="mt-1.5 text-xs text-muted">{{ __('messages.applications.form.docs_after_save') }}</p>
                            <a href="{{ route('applications.show', ['application' => $draft, 'tab' => 'documents']) }}" class="mt-2 inline-flex text-xs font-semibold text-primary-700 hover:underline">{{ __('messages.applications.form.open_docs') }}</a>
                        @else
                            <p class="mt-1.5 text-xs text-muted">{{ __('messages.applications.form.docs_hint') }}</p>
                        @endif
                    </section>

                    <section class="sf-card p-4">
                        <h3 class="text-sm font-bold">{{ __('messages.applications.form.ref') }}</h3>
                        @if ($draft)
                            <p class="mt-1.5 bidi-ltr text-start text-base font-bold">{{ $draft->reference }}</p>
                            <a href="{{ route('applications.show', $draft) }}" class="mt-1 inline-flex text-xs font-semibold text-primary-700 hover:underline">{{ __('messages.applications.form.open_application') }}</a>
                        @else
                            <p class="mt-1.5 text-xs text-muted">{{ __('messages.applications.form.ref_hint') }}</p>
                        @endif
                    </section>

                    <section class="sf-card p-4">
                        <h3 class="text-sm font-bold">{{ __('messages.applications.form.proxy') }}</h3>
                        <p class="mt-1.5 text-xs text-muted">
                            @if ($proxyPolicy === null)
                                [{{ __('messages.applications.form.proxy_pending') }}]
                            @elseif ($proxyPolicy)
                                {{ __('messages.applications.form.proxy_allowed') }}
                            @else
                                {{ __('messages.applications.form.proxy_denied') }}
                            @endif
                        </p>
                    </section>
                </aside>
            </form>

            @push('scripts')
                <script>
                    function sfLeadApplication(state, fromLead) {
                        return {
                            ...state,
                            fromLead,
                            isFromLead(key) { return this[key] !== '' && this[key] === this.fromLead[key]; },
                            get checklist() {
                                return [
                                    { key: 'bg', done: this.branch !== '' && this.grade !== '',
                                      label: this.branch !== '' && this.grade !== '' ? @js(__('messages.applications.form.r_branch_grade')) : @js(__('messages.applications.form.r_branch_grade_missing')),
                                      hint: @js(__('messages.applications.form.r_branch_grade_hint')) },
                                    { key: 'year', done: this.year !== '', label: @js(__('messages.applications.form.r_year')), hint: @js(__('messages.applications.form.r_year_hint')) },
                                    { key: 'legal', done: this.last_name.trim() !== '' && this.birth_date !== '', label: @js(__('messages.applications.form.r_legal')), hint: @js(__('messages.applications.form.r_legal_hint')) },
                                    { key: 'rel', done: this.relation !== '', label: @js(__('messages.applications.form.r_relation')), hint: @js(__('messages.applications.form.r_relation_hint')) },
                                    { key: 'docs', done: false, label: @js(__('messages.applications.form.r_docs')), hint: @js(__('messages.applications.form.r_docs_hint')) },
                                ];
                            },
                            get missing() { return this.checklist.filter(i => !i.done).length; },
                        };
                    }
                </script>
            @endpush
        @endif

    </div>

    {{-- إنشاء مهمة (C-4) — على هذه الفرصة، ومسؤولها مسؤول الفرصة تلقائيًا --}}
    @if ($taskWhy === null)
        <div x-data="{ open: false, title: '' }" x-on:sf-open-task.window="open = true; title = ($event.detail && $event.detail.title) || ''" x-cloak>
            <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="sf-task-title">
                    <form method="POST" action="{{ route('leads.tasks.store', $lead) }}" class="p-5 space-y-4">
                        @csrf
                        <div class="flex items-center justify-between">
                            <div>
                                <h2 id="sf-task-title" class="text-sm font-semibold font-display">{{ __('messages.leads.file.task_title') }}</h2>
                                <p class="mt-0.5 text-[11px] text-muted">{{ __('m02.file.task_modal_hint', ['name' => $lead->assignee?->name ?? '—']) }}</p>
                            </div>
                            <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                        </div>
                        <div>
                            <label for="task-title" class="sf-field-label">{{ __('m02.task.attributes.title') }} <span class="text-red-500">*</span></label>
                            <input id="task-title" name="title" x-model="title" class="sf-input w-full" required maxlength="160">
                        </div>
                        <x-form-field name="due_at" type="datetime-local" :label="__('m02.task.attributes.due_at')" id="task-due" required bag="m02" />
                        <x-form-field name="notes" type="textarea" :label="__('m02.task.attributes.notes')" id="task-notes" bag="m02" />
                        <div class="flex items-center justify-end gap-2">
                            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.leads.file.task_save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @if ($canRecord)
        {{-- ملاحظة داخلية مؤرّخة باسم كاتبها — لا تُرسل لولي الأمر --}}
        <div x-data="{ open: false }" x-on:sf-open-note.window="open = true" x-cloak>
            <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="sf-note-title">
                    <form method="POST" action="{{ route('leads.notes.store', $lead) }}" class="p-5 space-y-4">
                        @csrf
                        <h2 id="sf-note-title" class="text-sm font-semibold font-display">{{ __('messages.leads.file.add_note') }}</h2>
                        <x-form-field name="body" type="textarea" :label="__('m02.file.note_body')" id="note-body" :hint="__('m02.file.notes_hint')" required bag="m02" />
                        <div class="flex items-center justify-end gap-2">
                            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.leads.file.add_note') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- m01m02: تسجيل مكالمة — نشاط في الرحلة؛ لا يغيّر المرحلة ولا يغلق مهمة --}}
        @if ($callWhy === null)
            <div x-data="{ open: false }" x-on:sf-open-call.window="open = true" x-cloak>
                <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                    <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="sf-call-title">
                        <form method="POST" action="{{ route('leads.calls.store', $lead) }}" class="p-5 space-y-4">
                            @csrf
                            <div>
                                <h2 id="sf-call-title" class="text-sm font-semibold font-display">{{ __('m01m02.calls.log') }}</h2>
                                <p class="mt-0.5 text-[11px] text-muted">{{ __('m01m02.calls.hint') }}</p>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <x-form-field name="direction" type="select" :label="__('m01m02.calls.f_direction')" id="call-direction" bag="m02" value="out"
                                    :options="['out' => __('m01m02.calls.direction.out'), 'in' => __('m01m02.calls.direction.in')]" />
                                <x-form-field name="connected" type="select" :label="__('m01m02.calls.f_connected')" id="call-connected" bag="m02" value="1"
                                    :options="['1' => __('m01m02.calls.connected'), '0' => __('m01m02.calls.not_connected')]" />
                                <x-form-field name="duration_minutes" type="number" :label="__('m01m02.calls.f_duration')" id="call-duration" bag="m02" />
                                <x-form-field name="called_at" type="datetime-local" :label="__('m01m02.calls.f_called_at')" id="call-at" bag="m02" :hint="__('m01m02.calls.f_called_at_hint')" />
                            </div>
                            <x-form-field name="summary" type="textarea" :label="__('m01m02.calls.f_summary')" id="call-summary" bag="m02" :hint="__('m01m02.calls.result_pending')" />
                            <div class="flex items-center justify-end gap-2">
                                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m01m02.calls.log') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        {{-- m01m02: «تعديل» كل بطاقة في نظرة عامة — يحفظ حقول البطاقة وحدها (leads.profile.update) --}}
        <div x-data="{ section: null }" x-on:sf-edit-section.window="section = $event.detail" x-cloak>
            @foreach (['guardian', 'child', 'interest'] as $section)
                <div x-show="section === '{{ $section }}'" class="sf-modal-backdrop" @keydown.escape.window="section = null">
                    <div class="sf-modal-panel" @click.outside="section = null" role="dialog" aria-modal="true" aria-labelledby="sf-sec-{{ $section }}">
                        <form method="POST" action="{{ route('leads.profile.update', [$lead, $section]) }}" class="p-5 space-y-4">
                            @csrf
                            @method('PATCH')
                            <h2 id="sf-sec-{{ $section }}" class="text-sm font-semibold font-display">{{ __('m01m02.file.edit') }} — {{ __('m01m02.file.'.$section) }}</h2>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @if ($section === 'guardian')
                                    <x-form-field name="guardian_name" :label="__('m01m02.file.f.name')" id="sec-gn" bag="m02" :value="$lead->guardian_name" />
                                    <x-form-field name="guardian_relation" type="select" :label="__('m01m02.file.f.relation')" id="sec-gr" bag="m02" :value="$lead->guardian_relation" :placeholder="__('m02.list.not_set')"
                                        :options="collect($relations)->mapWithKeys(fn ($r) => [$r => $r])->put($lead->guardian_relation ?? '', $lead->guardian_relation ?? '')->filter()->all()" />
                                    <x-form-field name="phone" :label="__('m01m02.file.f.phone')" id="sec-gp" bag="m02" :value="$lead->phone" required />
                                    <x-form-field name="email" type="email" :label="__('m01m02.file.f.email')" id="sec-ge" bag="m02" :value="$lead->email" />
                                    <x-form-field name="preferred_language" :label="__('m01m02.file.f.language')" id="sec-gl" bag="m02" :value="$lead->preferred_language" />
                                @elseif ($section === 'child')
                                    <x-form-field name="first_name" :label="__('m01m02.file.f.first_name')" id="sec-cf" bag="m02" :value="$lead->first_name" required />
                                    <x-form-field name="last_name" :label="__('m01m02.file.f.last_name')" id="sec-cl" bag="m02" :value="$lead->last_name" />
                                    <x-form-field name="birth_date" type="date" :label="__('m01m02.file.f.birth_date')" id="sec-cb" bag="m02" :value="$lead->birth_date?->format('Y-m-d')" />
                                    <x-form-field name="english_name" :label="__('m01m02.file.f.english_name')" id="sec-ce" bag="m02" :value="$lead->english_name" />
                                @else
                                    <x-form-field name="grade" :label="__('m01m02.file.f.grade')" id="sec-ig" bag="m02" :value="$lead->grade" />
                                    <x-form-field name="academic_year_id" type="select" :label="__('m01m02.file.f.year')" id="sec-iy" bag="m02" :value="$lead->academic_year_id" :placeholder="__('m02.list.not_set')"
                                        :options="$years->pluck('name', 'id')->all()" />
                                    <div class="sm:col-span-2"><x-form-field name="interests" type="textarea" :label="__('m01m02.file.f.interests')" id="sec-ii" bag="m02" :value="$lead->interests" /></div>
                                @endif
                            </div>
                            <p class="text-[11px] text-muted">{{ __('m02.file.unknown_fields') }}</p>
                            <div class="flex items-center justify-end gap-2">
                                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="section = null">{{ __('messages.common.cancel') }}</button>
                                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- تغيير المسؤول — المهام النشطة تتبعه، ولا يُلغى الإسناد مع مهام مفتوحة --}}
        <div x-data="{ open: false }" x-on:sf-open-assignee.window="open = true" x-cloak>
            <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="sf-assignee-title">
                    <form method="POST" action="{{ route('leads.assign', $lead) }}" class="p-5 space-y-4">
                        @csrf
                        @method('PATCH')
                        <h2 id="sf-assignee-title" class="text-sm font-semibold font-display">{{ __('m02.file.actions.change_assignee') }}</h2>
                        <x-form-field name="assigned_to" type="select" :label="__('messages.leads.assigned_to')" id="assignee-select" bag="m02"
                            :value="$lead->assigned_to" :placeholder="__('messages.leads.file.unassigned')"
                            :options="$assignees->pluck('name', 'id')->all()" :hint="__('m02.file.assignee_hint')" />
                        <div class="flex items-center justify-end gap-2">
                            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @if (! $lead->isClosed() && $closeWhy === null)
            <x-confirmation-dialog
                name="close-lead"
                :action="route('leads.close', $lead)"
                :title="__('m02.file.close_title')"
                :message="__('m02.file.close_message')"
                :confirm-label="__('m02.file.actions.close')"
                tone="danger"
                reason-name="close_reason"
                :reason-label="__('m02.file.close_reason')"
                :reason-required="true" />
        @endif
    @endif

    {{-- تعديل البيانات — حوار --}}
    <div x-data="{ open: false }" x-on:sf-open-edit.window="open = true; if ($event.detail && $event.detail.focus) { $nextTick(() => $refs.notes && $refs.notes.focus()) }" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.leads.edit') }}">
                <form method="POST" action="{{ route('leads.update', $lead) }}" class="p-5">
                    @csrf
                    @method('PATCH')

                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.leads.edit') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.leads.field_first_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="first_name" class="mt-1 w-full" value="{{ old('first_name', $lead->first_name) }}" required />
                            <x-input-error :messages="$errors->get('first_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_last_name') }}</x-input-label>
                            <x-text-input name="last_name" class="mt-1 w-full" value="{{ old('last_name', $lead->last_name) }}" />
                            <x-input-error :messages="$errors->get('last_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_english_name') }}</x-input-label>
                            <x-text-input name="english_name" class="mt-1 w-full" value="{{ old('english_name', $lead->english_name) }}" />
                            <x-input-error :messages="$errors->get('english_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_phone') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="phone" class="mt-1 w-full bidi-ltr text-right" value="{{ old('phone', $lead->phone) }}" required />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_email') }}</x-input-label>
                            <x-text-input name="email" type="email" class="mt-1 w-full" value="{{ old('email', $lead->email) }}" />
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_birth_date') }}</x-input-label>
                            <x-text-input name="birth_date" type="date" class="mt-1 w-full" value="{{ old('birth_date', $lead->birth_date?->format('Y-m-d')) }}" />
                            <x-input-error :messages="$errors->get('birth_date')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_guardian') }}</x-input-label>
                            <x-text-input name="guardian_name" class="mt-1 w-full" value="{{ old('guardian_name', $lead->guardian_name) }}" />
                            <x-input-error :messages="$errors->get('guardian_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_guardian_relation') }}</x-input-label>
                            <select name="guardian_relation" class="sf-input mt-1 w-full">
                                <option value="">{{ __('messages.leads.none') }}</option>
                                @foreach (collect($relations)->push($lead->guardian_relation)->filter()->unique() as $rel)
                                    <option value="{{ $rel }}" @selected(old('guardian_relation', $lead->guardian_relation) === $rel)>{{ $rel }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('guardian_relation')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.assigned_to') }}</x-input-label>
                            <select name="assigned_to" class="sf-input mt-1 w-full">
                                <option value="">{{ __('messages.leads.none') }}</option>
                                @foreach ($assignees as $assignee)
                                    <option value="{{ $assignee->id }}" @selected($lead->assigned_to === $assignee->id)>{{ $assignee->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('assigned_to')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="edit-grade">{{ __('messages.leads.field_stage') }}</x-input-label>
                            <x-text-input id="edit-grade" name="grade" class="mt-1 w-full" value="{{ old('grade', $lead->grade) }}" />
                            <x-input-error :messages="$errors->get('grade')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="edit-year">{{ __('messages.leads.filter_year') }}</x-input-label>
                            <select id="edit-year" name="academic_year_id" class="sf-input mt-1 w-full">
                                <option value="">{{ __('m02.list.not_set') }}</option>
                                @foreach ($years as $y)
                                    <option value="{{ $y->id }}" @selected((string) old('academic_year_id', $lead->academic_year_id) === (string) $y->id)>{{ $y->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('academic_year_id')" class="mt-1" />
                        </div>
                        <div class="col-span-1 sm:col-span-2">
                            <x-input-label>{{ __('messages.leads.field_notes') }}</x-input-label>
                            <textarea name="notes" rows="3" class="sf-input mt-1 w-full" x-ref="notes">{{ old('notes', $lead->notes) }}</textarea>
                            <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            <x-icon name="check" class="w-4 h-4" />
                            {{ __('messages.leads.save_changes') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- استفسار / رد — حوار --}}
    <div x-data="{ open: false }" x-on:sf-open-compose.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.leads.compose_title') }}">
                <form method="POST" action="{{ route('leads.inquiries.store', $lead) }}" class="p-5">
                    @csrf

                    @if ($errors->has('inquiry_form'))
                        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                            {{ $errors->first('inquiry_form') }}
                        </div>
                    @endif

                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-sm font-semibold font-display">{{ __('messages.leads.compose_title') }}</h2>
                            <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.leads.compose_hint') }}</p>
                        </div>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.leads.field_channel') }} <span class="text-red-500">*</span></x-input-label>
                            <select name="channel" class="sf-input mt-1 w-full">
                                @foreach ($channels as $channel)
                                    <option value="{{ $channel }}">{{ __('messages.leads.channels.' . $channel) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_direction') }} <span class="text-red-500">*</span></x-input-label>
                            <select name="direction" class="sf-input mt-1 w-full">
                                <option value="out">{{ __('messages.leads.direction_out') }}</option>
                                <option value="in">{{ __('messages.leads.direction_in') }}</option>
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.common.status') }}</x-input-label>
                            <select name="status" class="sf-input mt-1 w-full">
                                @foreach ($inquiryStatuses as $inquiryStatus)
                                    <option value="{{ $inquiryStatus }}">{{ __('messages.leads.inquiry_statuses.' . $inquiryStatus) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-span-1 sm:col-span-3">
                            <x-input-label for="compose-topic">{{ __('m02.inquiries.cols.topic') }}</x-input-label>
                            <input id="compose-topic" name="topic" maxlength="160" class="sf-input mt-1 w-full" value="{{ old('topic') }}">
                            <p class="mt-1 text-[11px] text-muted">{{ __('m02.file.compose_hint') }}</p>
                        </div>
                        <div class="col-span-1 sm:col-span-3">
                            <x-input-label>{{ __('messages.leads.compose') }} <span class="text-red-500">*</span></x-input-label>
                            <textarea name="content" rows="4" class="sf-input mt-1 w-full" required placeholder="{{ __('messages.leads.compose_placeholder') }}">{{ old('content') }}</textarea>
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            <x-icon name="send" class="w-4 h-4" />
                            {{ __('messages.leads.respond') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>