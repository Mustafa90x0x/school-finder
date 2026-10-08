{{--
    M02 — نظرة عامة (لوحة التصميم ص 2). أربعة مؤشرات يفتح كلٌّ منها عرضه المحفوظ، و«يحتاج انتباهك»:
    كل بند سجلٌّ باسمه ومعه فعله المباشر (يستدعي الخادم الحقيقي) — وما نُفِّذ يخرج لأن سببه زال.
    شاشة تشغيلية لا تحليلية: لا مشاهدات ولا نقرات ولا إنفاق.
--}}
@php
    $total = collect($attention)->sum('count');
    $kpiCards = [
        'new' => route('leads.index', ['tab' => 'all', 'view' => 'new']),
        'needs_follow_up' => route('leads.index', ['tab' => 'all', 'view' => 'needs_follow_up']),
        'upcoming_visits' => route('leads.index', ['tab' => 'all', 'view' => 'visit_booked']),
        'ready' => route('leads.index', ['tab' => 'all', 'view' => 'ready']),
    ];
    $when = fn ($at) => $at === null ? '—' : ($at->isToday()
        ? __('m02.overview.today_at', ['time' => $at->format('H:i')])
        : ($at->isYesterday() ? __('m02.overview.yesterday_at', ['time' => $at->format('H:i')]) : ($at->isTomorrow() ? __('m02.overview.tomorrow_at', ['time' => $at->format('H:i')]) : $at->translatedFormat('j F H:i'))));
    $noPerm = __('m02.inquiry.reasons.no_permission');
    $groups = [
        'no_reply' => ['color' => 'red'],
        'unconfirmed_visits' => ['color' => 'amber'],
        'ready' => ['color' => 'teal'],
        'overdue_tasks' => ['color' => 'red'],
    ];
    $rowCls = 'grid grid-cols-1 md:grid-cols-[minmax(0,1.1fr)_minmax(0,0.8fr)_minmax(0,1.3fr)_auto] items-center gap-x-6 gap-y-2 py-3 border-t border-line';
@endphp

<p class="text-sm text-muted">{{ __('m01m02.overview.intro') }}</p>

@include('leads._scope_chips')

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    @foreach ($kpiCards as $key => $url)
        <a href="{{ $url }}" class="sf-card p-5 hover:border-primary-200 block">
            <div class="text-xs text-muted">{{ __('m02.overview.kpis.'.$key) }}</div>
            <div class="mt-1 text-3xl font-display font-bold tabular-nums">{{ Number::format($kpis[$key]) }}</div>
            <div class="mt-2 text-xs text-muted">{{ __('m02.overview.kpi_hints.'.$key) }}</div>
            <div class="mt-3 text-xs text-primary-700">{{ __('m02.overview.kpi_links.'.$key) }} ←</div>
        </a>
    @endforeach
</div>

<section aria-labelledby="att-title" class="space-y-3 pt-2">
    <div>
        <div class="flex flex-wrap items-center gap-3">
            <h2 id="att-title" class="text-xl font-bold font-display">{{ __('m02.overview.attention') }}</h2>
            <span class="sf-badge badge-gray" role="status">{{ $total === 0 ? __('m02.overview.empty_title') : __('m02.overview.attention_count', ['count' => Number::format($total)]) }}</span>
        </div>
        <p class="mt-1 text-xs text-muted">{!! __('m01m02.overview.attention_hint') !!}</p>
    </div>

    @if ($total === 0)
        <section class="sf-card">
            <x-state-empty icon="check" :title="__('m02.overview.empty_title')" :hint="__('m01m02.overview.all_clear')" />
        </section>
    @endif

    @foreach ($groups as $key => $g)
        {{-- fx-leads (ص 2): الأقسام الأربعة ظاهرة دائمًا كما في التصميم، والفارغ منها بسطر فارغ --}}
        @continue($total === 0)
        <section class="sf-card px-5 pt-4 pb-2" aria-labelledby="att-{{ $key }}">
            <div class="flex items-center gap-2">
                <h3 id="att-{{ $key }}" class="text-base font-bold font-display">{{ __('m02.overview.sections.'.$key) }}</h3>
                <span class="sf-tab-count">{{ Number::format($attention[$key]['count']) }}</span>
            </div>
            <p class="mt-1 mb-3 text-xs text-muted">{{ __('m02.overview.section_hints.'.$key) }}</p>
            @if ($attention[$key]['count'] === 0)
                <p class="border-t border-line py-3 text-sm text-muted">{{ __('fx_leads.overview.section_empty') }}</p>
            @endif

            @foreach ($attention[$key]['items'] as $item)
                <div class="{{ $rowCls }}">
                    @switch($key)
                        @case('no_reply')
                            @php $states = \App\Services\InquiryService::actionStates($item, auth()->user()); @endphp
                            <a href="{{ route('leads.show', ['opportunity' => $item->opportunity_id, 'tab' => 'inquiries']) }}" class="font-semibold hover:underline">{{ $item->opportunity?->contact_name }}</a>
                            <span class="text-xs text-muted">{{ __('m02.overview.received', ['when' => $when($item->sent_at ?? $item->created_at)]) }}</span>
                            <span class="text-sm">{{ $item->topic ?: \Illuminate\Support\Str::limit($item->content, 60) }}</span>
                            <div class="flex gap-2 md:justify-end">
                                @if ($canRecord)
                                    <a href="{{ route('leads.index', ['tab' => 'inquiries', 'inquiry' => $item->id]) }}#reply" class="sf-btn sf-btn-primary">{{ __('m01m02.overview.record_reply') }}</a>
                                @else
                                    <x-action-button :disabled="true" :reason="$noPerm" reason-display="hidden">{{ __('m01m02.overview.record_reply') }}</x-action-button>
                                @endif
                                <a href="{{ route('leads.index', ['tab' => 'inquiries', 'inquiry' => $item->id]) }}" class="sf-btn sf-btn-secondary">{{ __('m02.overview.actions.open_conversation') }}</a>
                            </div>
                            @break

                        @case('unconfirmed_visits')
                            <a href="{{ route('leads.show', ['opportunity' => $item->opportunity_id, 'tab' => 'visits']) }}" class="font-semibold hover:underline">{{ $item->opportunity?->contact_name }}</a>
                            <span class="text-xs text-muted">{{ $when($item->scheduled_at) }}</span>
                            <span class="text-sm">{{ $item->type_label }}{{ $item->branch_id && $item->opportunity?->branch ? ' · '.$item->opportunity->branch->name : '' }}</span>
                            <div class="flex gap-2 md:justify-end">
                                @if ($canVisits)
                                    <form method="POST" action="{{ route('visits.confirm', $item) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="sf-btn sf-btn-primary">{{ __('m02.overview.actions.confirm_visit') }}</button>
                                    </form>
                                @else
                                    <x-action-button :disabled="true" :reason="__('messages.ui.permission_required', ['permission' => 'm03.record'])" reason-display="hidden">{{ __('m02.overview.actions.confirm_visit') }}</x-action-button>
                                @endif
                                <a href="{{ route('leads.show', ['opportunity' => $item->opportunity_id, 'tab' => 'visits']) }}" class="sf-btn sf-btn-secondary">{{ __('m02.overview.actions.open_visit') }}</a>
                            </div>
                            @break

                        @case('ready')
                            @php $why = \App\Services\LeadListService::startApplicationBlocker($item, $canApply); @endphp
                            <a href="{{ route('leads.show', $item) }}" class="font-semibold hover:underline">{{ $item->contact_name }}</a>
                            <span class="text-xs text-muted">{{ __('m01m02.overview.last_activity', ['when' => $item->last_activity_at?->diffForHumans() ?? '—']) }}</span>
                            <span class="text-sm">{{ $item->first_name ?: __('m02.list.not_set') }} · {{ $item->grade ?: __('m02.list.not_set') }}</span>
                            <div class="flex gap-2 md:justify-end">
                                @if ($why === null)
                                    <form method="POST" action="{{ route('leads.application.start', $item) }}">
                                        @csrf
                                        <button type="submit" class="sf-btn sf-btn-primary">{{ __('m02.list.start_application') }}</button>
                                    </form>
                                @else
                                    <x-action-button :disabled="true" :reason="$why" reason-display="hidden">{{ __('m02.list.start_application') }}</x-action-button>
                                @endif
                                <a href="{{ route('leads.show', $item) }}" class="sf-btn sf-btn-secondary">{{ __('m02.overview.actions.open_lead') }}</a>
                            </div>
                            @break

                        @case('overdue_tasks')
                            @php $allowed = \App\Services\TaskService::allowedActions($item); @endphp
                            <a href="{{ route('leads.show', ['opportunity' => $item->opportunity_id, 'tab' => 'tasks']) }}" class="font-semibold hover:underline">{{ $item->opportunity?->contact_name }}</a>
                            <span class="text-xs text-muted">{{ __('m02.tasks.due_label', ['bucket' => __('m02.task.buckets.overdue')]) }}</span>
                            <span class="text-sm">{{ $item->title }} · {{ $item->assignee?->name ?? '—' }}</span>
                            <div class="flex gap-2 md:justify-end">
                                @if ($canRecord && in_array('complete', $allowed, true))
                                    <details class="relative">
                                        <summary class="sf-btn sf-btn-primary list-none cursor-pointer">{{ __('m01m02.overview.complete_task') }}</summary>
                                        <form method="POST" action="{{ route('leads.tasks.action', ['opportunity' => $item->opportunity_id, 'task' => $item->id, 'action' => 'complete']) }}" class="absolute z-30 mt-2 end-0 w-72 sf-card shadow-pop p-3 space-y-3 text-start">
                                            @csrf
                                            <x-form-field name="result" type="textarea" :label="__('m02.task.attributes.result')" :id="'ov-task-'.$item->id" required bag="m02" />
                                            <button type="submit" class="sf-btn sf-btn-primary w-full">{{ __('m02.tasks.actions.complete') }}</button>
                                        </form>
                                    </details>
                                @else
                                    <x-action-button :disabled="true" :reason="$canRecord ? __('m02.tasks.reason_finished', ['status' => $item->status_label]) : $noPerm" reason-display="hidden">{{ __('m01m02.overview.complete_task') }}</x-action-button>
                                @endif
                                <a href="{{ route('leads.index', ['tab' => 'followups', 'view' => 'overdue']) }}" class="sf-btn sf-btn-secondary">{{ __('m02.overview.actions.open_task') }}</a>
                            </div>
                            @break
                    @endswitch
                </div>
            @endforeach
            @if ($attention[$key]['count'] > $attention[$key]['items']->count())
                <p class="border-t border-line py-2 text-xs text-muted">{{ __('m01m02.overview.more', ['count' => Number::format($attention[$key]['count'] - $attention[$key]['items']->count())]) }}</p>
            @endif
        </section>
    @endforeach

    <div class="sf-card px-5 py-3 flex items-start gap-3 text-xs text-muted">
        <x-icon name="info" class="w-4 h-4 shrink-0 mt-0.5" />
        <p>{!! __('m01m02.overview.footnote') !!}</p>
    </div>
</section>
