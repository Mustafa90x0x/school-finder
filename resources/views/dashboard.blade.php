@php
/*
 * M01 — الرئيسية (تصميم S01): إجراءات سريعة · تعريفات الأرقام (قابلة للإخفاء) ·
 * العمل المطلوب اليوم · ملخص الفرص ومصادرها · زيارات اليوم ·
 * التقديم والقبول · المقاعد · الحملات الجارية. الأرقام حيّة من الموديول المالك ($data).
 */
$modelLabel = config('schoolfinder.attribution.model_codified') ? __('messages.reports.attribution.model_manual') : __('messages.dashboard.model_pending');
$meta = __('messages.dashboard.meta', [
    'branches' => $branchLabel,
    'year' => $year?->name ?? '—',
    'days' => $data['days'],
    'time' => $data['generated_at']->format('H:i'),
]);
$pipelineMax = max(1, ...array_values($data['pipeline']));
$pipelineColors = ['new' => 'bg-blue-700', 'contacted' => 'bg-primary-700', 'applied' => 'bg-primary-500', 'closed' => 'bg-gray-500'];
$arrow = '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.25 12H3.75M3.75 12l6-6M3.75 12l6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
@endphp

<x-app-layout
    :active="'M01'"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => __('messages.dashboard.title')],
    ]"
>
    <div x-data="{ defs: (() => { try { return localStorage.getItem('sf-dash-defs') !== '0'; } catch (e) { return true; } })() }"
         x-effect="(() => { const v = defs ? '1' : '0'; try { localStorage.setItem('sf-dash-defs', v); } catch (e) {} })()">

        {{-- fx-leads (ص 1): الأزرار بجانب العنوان لا في سطر وحدها — العنوان يتقلّص ويلتف وصفه --}}
        <div class="px-4 lg:px-8 pt-6 lg:pt-8 pb-4">
            <div class="flex flex-wrap xl:flex-nowrap items-center justify-between gap-4">
                <div class="min-w-0 xl:flex-1">
                    <h1 class="text-2xl lg:text-[2rem] font-bold font-display leading-tight">{{ __('messages.dashboard.title') }}</h1>
                    <p class="text-sm text-muted mt-1.5">{{ $meta }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0 max-w-full">
                <button type="button" class="sf-btn sf-btn-secondary" @click="defs = !defs" :aria-expanded="defs.toString()" aria-controls="sf-dash-defs">
                    <x-icon name="info" class="w-4 h-4" />
                    <span x-text="defs ? @js(__('messages.dashboard.hide_defs')) : @js(__('messages.dashboard.show_defs'))">{{ __('messages.dashboard.hide_defs') }}</span>
                </button>
                @if ($can['leads_record'])
                    <a href="{{ route('leads.index', ['tab' => 'followups', 'new_task' => 1]) }}" class="sf-btn sf-btn-secondary">{{ __('messages.dashboard.actions.new_task') }}</a>
                @endif
                @if ($can['visits_record'])
                    <a href="{{ route('visits.index', ['new' => 1]) }}" class="sf-btn sf-btn-secondary">{{ __('messages.dashboard.actions.book_visit') }}</a>
                @endif
                @if ($can['applications_record'] && $can['leads'])
                    <a href="{{ route('leads.index', ['tab' => 'overview', 'start' => 1]) }}" class="sf-btn sf-btn-secondary">{{ __('messages.dashboard.actions.start_application') }}</a>
                @endif
                @if ($can['campaigns_record'])
                    <a href="{{ route('campaigns.create', ['step' => 1]) }}" class="sf-btn sf-btn-secondary">{{ __('messages.dashboard.actions.new_campaign') }}</a>
                @endif
                @if ($can['leads_record'])
                    <a href="{{ route('leads.index', ['new' => 1]) }}" class="sf-btn sf-btn-primary">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.dashboard.actions.add_lead') }}
                    </a>
                @endif
                </div>
            </div>
        </div>

        <div class="px-4 lg:px-8 pb-10 space-y-5">

            {{-- تعريفات الأرقام --}}
            <section id="sf-dash-defs" class="sf-card p-5 lg:p-6" x-show="defs" x-cloak aria-label="{{ __('messages.dashboard.show_defs') }}">
                <dl class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-x-8 gap-y-4 text-sm">
                    @foreach (['lead', 'inquiry', 'visit', 'accepted'] as $key)
                        <div>
                            <dt class="font-bold">{{ __('messages.dashboard.defs.' . $key) }}</dt>
                            <dd class="mt-1 text-muted leading-relaxed">{{ __('messages.dashboard.defs.' . $key . '_def') }}</dd>
                        </div>
                    @endforeach
                    <div class="sm:col-span-2 xl:col-span-4">
                        <dt class="font-bold">{{ __('messages.dashboard.defs.campaigns') }}</dt>
                        <dd class="mt-1 text-muted leading-relaxed">{{ __('m01m02.dash.campaigns_def') }}</dd>
                    </div>
                </dl>
            </section>

            @php
                $show = [
                    'work' => $can['leads'] || $can['applications'],
                    'pipeline' => $can['leads'],
                    'visits' => $can['visits'],
                    'applications' => $can['applications'],
                    'seats' => $can['seats'],
                    'campaigns' => $can['campaigns'] || $can['leads'],
                    'quality' => $can['leads'],
                ];
                $anySection = in_array(true, $show, true);
                $linkCls = 'inline-flex items-center gap-1 text-sm font-semibold text-primary-700 hover:underline';
            @endphp

            @if (! $anySection)
                {{-- نقص صلاحية: الرئيسية متاحة لكن لا موديول يُغذّي بطاقاتها ضمن نطاقك --}}
                <section class="sf-card">
                    <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                        <x-icon name="lock" class="w-5 h-5 text-muted" />
                        <h2 class="text-base font-semibold">{{ __('m01m02.dash.perm_title') }}</h2>
                        <p class="max-w-md text-sm text-muted leading-relaxed">{{ __('m01m02.dash.perm_body') }}</p>
                    </div>
                </section>
            @elseif (! $data['has_data'])
                {{-- لا توجد بيانات بعد: لا فرصة ولا طلب في النطاق — الأرقام لا تُعرض أصفارًا --}}
                <section class="sf-card">
                    <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                        <x-icon name="calendar" class="w-5 h-5 text-muted" />
                        <h2 class="text-base font-semibold">{{ __('m01m02.dash.empty_title') }}</h2>
                        <p class="max-w-md text-sm text-muted leading-relaxed">{{ __('m01m02.dash.empty_body') }}</p>
                        @if (\App\Services\PermissionScopeService::can(auth()->user(), 'M11', 'screen'))
                            <a href="{{ route('settings.readiness.index') }}" class="sf-btn sf-btn-primary mt-2">{{ __('m01m02.dash.empty_cta') }}</a>
                        @endif
                    </div>
                </section>
            @else

            {{-- العمل المطلوب اليوم --}}
            @if ($show['work'])
            @php
                $workLinks = [
                    'unassigned' => $can['leads'] ? route('leads.index', ['assignee' => 'none']) : null,
                    'inquiries' => $can['leads'] ? route('leads.index', ['tab' => 'inquiries']) : null,
                    'overdue' => $can['leads'] ? route('leads.index', ['tab' => 'followups', 'due' => 1]) : null,
                    'review' => $can['applications'] ? route('applications.index', ['status' => 'docs_review']) : null,
                ];
            @endphp
            <section class="sf-card" aria-labelledby="sf-work-title">
                <div class="flex items-center justify-between gap-3 px-6 pt-5 pb-4 border-b border-line">
                    <h2 id="sf-work-title" class="text-lg font-bold font-display">{{ __('messages.dashboard.work.title') }}</h2>
                    @if ($can['leads'])
                        <a href="{{ route('leads.index', ['tab' => 'overview']) }}" class="text-xs text-primary-700 underline underline-offset-2">{{ __('m01m02.dash.leads_overview') }} ←</a>
                    @endif
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 divide-y sm:divide-y-0 divide-line sm:[&>*+*]:border-s sm:[&>*+*]:border-line">
                    @foreach ($data['work'] as $key => $item)
                        <div class="px-6 py-5">
                            <p class="text-sm font-semibold">{{ __('messages.dashboard.work.' . $key) }}</p>
                            <p class="mt-1 text-4xl font-bold font-display tabular-nums">{{ Number::format($item['count']) }}</p>
                            <p class="mt-1 text-xs text-muted min-h-5 leading-relaxed">{{ $item['hint'] ?? '' }}</p>
                            @if ($workLinks[$key])
                                <a href="{{ $workLinks[$key] }}" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:underline">{{ __('messages.dashboard.work.open') }} ←</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
            @endif

            @if ($show['pipeline'] || $show['visits'])
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 items-stretch">
                {{-- ملخص الفرص --}}
                @if ($show['pipeline'])
                <section class="sf-card p-6 xl:col-span-2" aria-labelledby="sf-pipe-title">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="sf-pipe-title" class="text-lg font-bold font-display">{{ __('messages.dashboard.pipeline.title') }}</h2>
                        <a href="{{ route('leads.index', ['tab' => 'all']) }}" class="text-xs text-primary-700">{{ __('messages.dashboard.pipeline.board') }} ←</a>
                    </div>
                    <div class="mt-5 grid grid-cols-1 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] gap-8">
                        <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4 self-start">
                            @foreach ($data['pipeline'] as $key => $count)
                                <div>
                                    <dt class="text-xs text-muted">{{ __('messages.dashboard.pipeline.' . $key) }}</dt>
                                    <dd class="mt-1 text-3xl font-bold font-display tabular-nums">{{ Number::format($count) }}</dd>
                                    <div class="mt-2 h-1 rounded-full bg-gray-100 overflow-hidden" role="img" aria-label="{{ Number::format($count) }}">
                                        <div class="h-full rounded-full {{ $pipelineColors[$key] }}" style="width: {{ (int) round($count * 100 / $pipelineMax) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </dl>
                        <div class="md:border-s md:border-line md:ps-8">
                            <h3 class="text-xs text-muted">{{ __('m01m02.dash.sources_head', ['count' => trans_choice('m01m02.units.leads', $data['pipeline']['new'], ['count' => Number::format($data['pipeline']['new'])])]) }}</h3>
                            @if ($data['sources'] === [])
                                <p class="mt-3 text-sm text-muted">{{ __('messages.dashboard.pipeline.empty') }}</p>
                            @else
                                <ul class="mt-2 text-sm">
                                    @foreach ($data['sources'] as $source)
                                        <li class="flex items-center justify-between gap-3 py-2">
                                            <span>{{ $source['label'] }}</span>
                                            <span class="font-bold tabular-nums font-display">{{ Number::format($source['count']) }} <span class="text-xs font-normal text-muted">· {{ $source['percent'] }}٪</span></span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                </section>
                @endif

                {{-- زيارات اليوم --}}
                @if ($show['visits'])
                <section class="sf-card" aria-labelledby="sf-visits-title">
                    <div class="flex items-center justify-between gap-3 px-6 pt-5 pb-4 border-b border-line">
                        <h2 id="sf-visits-title" class="text-lg font-bold font-display">{{ __('messages.dashboard.visits.title') }}</h2>
                        <a href="{{ route('visits.index', ['tab' => 'calendar', 'view' => 'day', 'date' => today()->format('Y-m-d')]) }}" class="text-xs text-primary-700">{{ __('messages.dashboard.visits.calendar') }} ←</a>
                    </div>
                    @if ($data['visits']->isEmpty())
                        <p class="px-6 py-8 text-sm text-muted text-center">{{ __('messages.dashboard.visits.empty') }}</p>
                    @else
                        <ul class="divide-y divide-line">
                            @foreach ($data['visits'] as $visit)
                                <li>
                                    <a href="{{ route('visits.index', ['tab' => 'calendar', 'view' => 'day', 'date' => $visit->scheduled_at->format('Y-m-d')]) }}" class="flex items-center gap-4 px-6 py-3.5 hover:bg-gray-100/50">
                                        <span class="w-14 shrink-0 text-base font-bold tabular-nums font-display" dir="ltr">{{ $visit->scheduled_at->format('H:i') }}</span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-semibold truncate">{{ trim(($visit->opportunity?->guardian_name ?: trim(($visit->opportunity?->first_name ?? '') . ' ' . ($visit->opportunity?->last_name ?? '')))) ?: '—' }}</span>
                                            <span class="block text-xs text-muted truncate">{{ $visit->branch?->name }}@if ($visit->responsible) · {{ $visit->responsible->name }}@endif</span>
                                        </span>
                                        <x-badge :color="$visit->display_color">{{ $visit->display_status_label }}</x-badge>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
                @endif
            </div>
            @endif

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 items-start">
                {{-- التقديم والقبول --}}
                @if ($show['applications'])
                @php $a = $data['applications']; @endphp
                <section class="sf-card p-6" aria-labelledby="sf-apps-title">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="sf-apps-title" class="text-lg font-bold font-display">{{ __('messages.dashboard.applications.title') }}</h2>
                        <a href="{{ route('applications.index') }}" class="text-xs text-primary-700">{{ __('messages.dashboard.applications.all') }} ←</a>
                    </div>
                    <dl class="mt-4 grid grid-cols-3 gap-3">
                        @foreach (['drafts' => 'draft', 'submitted' => 'submitted', 'awaiting' => 'decision'] as $key => $status)
                            <div class="rounded-xl bg-background px-3 py-4">
                                <dt class="text-xs text-muted">{{ __('messages.dashboard.applications.' . $key) }}</dt>
                                <dd class="mt-1 text-2xl font-bold font-display tabular-nums">
                                    <a href="{{ route('applications.index', ['status' => $status]) }}" class="hover:underline">{{ Number::format($a[$key]) }}</a>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                    <dl class="mt-3 grid grid-cols-2 gap-3">
                        <div class="rounded-xl border border-line px-3 py-4">
                            <dt class="text-xs text-muted">{{ __('messages.dashboard.applications.accepted') }}</dt>
                            <dd class="mt-1 text-2xl font-bold font-display tabular-nums">{{ Number::format($a['accepted']) }}</dd>
                            <dd class="mt-1 text-xs text-muted">{{ trans_choice('messages.dashboard.applications.accepted_hint', $a['not_enrolled'], ['count' => $a['not_enrolled']]) }}</dd>
                        </div>
                        <div class="rounded-xl border border-line px-3 py-4">
                            <dt class="text-xs text-muted">{{ __('messages.dashboard.applications.enrolled') }}</dt>
                            <dd class="mt-1 text-2xl font-bold font-display tabular-nums">{{ Number::format($a['enrolled']) }}</dd>
                            <dd class="mt-1 text-xs text-muted">{{ __('messages.dashboard.applications.enrolled_hint') }}</dd>
                        </div>
                    </dl>
                </section>
                @endif

                {{-- المقاعد --}}
                @if ($show['seats'])
                <section class="sf-card p-6" aria-labelledby="sf-seats-title">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="sf-seats-title" class="text-lg font-bold font-display">{{ __('messages.dashboard.seats.title') }}</h2>
                        <a href="{{ route('seats.index') }}" class="text-xs text-primary-700">{{ __('messages.dashboard.seats.link') }} ←</a>
                    </div>
                    @if ($data['seats'] === [])
                        <p class="mt-4 text-sm text-muted">{{ __('messages.dashboard.seats.empty') }}</p>
                    @else
                        <ul class="mt-4 space-y-4">
                            @foreach ($data['seats'] as $row)
                                @php $cap = max(1, $row['approved']); @endphp
                                <li>
                                    <div class="flex items-center justify-between text-sm">
                                        <span class="font-semibold">{{ $row['grade'] }}</span>
                                        <span class="text-xs text-muted">{{ __('messages.dashboard.seats.capacity', ['count' => Number::format($row['approved'])]) }}</span>
                                    </div>
                                    <div class="mt-1.5 flex h-2.5 w-full overflow-hidden rounded-full bg-gray-100" role="img"
                                         aria-label="{{ __('messages.dashboard.seats.detail', ['enrolled' => $row['enrolled'], 'holds' => $row['holds'], 'available' => $row['available']]) }}">
                                        <span class="h-full bg-primary-700" style="width: {{ min(100, (int) round($row['enrolled'] * 100 / $cap)) }}%"></span>
                                        <span class="h-full bg-primary-300" style="width: {{ min(100, (int) round($row['holds'] * 100 / $cap)) }}%"></span>
                                    </div>
                                    <p class="mt-1 text-xs text-muted">{{ __('messages.dashboard.seats.detail', ['enrolled' => Number::format($row['enrolled']), 'holds' => Number::format($row['holds']), 'available' => Number::format($row['available'])]) }}</p>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-4 flex items-center gap-4 text-xs text-muted" aria-hidden="true">
                            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-primary-700"></span>{{ __('messages.dashboard.seats.enrolled') }}</span>
                            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-primary-300"></span>{{ __('messages.dashboard.seats.holds') }}</span>
                            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-gray-100 border border-line"></span>{{ __('messages.dashboard.seats.available') }}</span>
                        </p>
                    @endif
                </section>
                @endif

                {{-- الحملات --}}
                @if ($show['campaigns'])
                <section class="sf-card overflow-hidden" aria-labelledby="sf-camp-title">
                    <div class="flex items-center justify-between gap-3 px-6 pt-5 pb-4">
                        <h2 id="sf-camp-title" class="text-lg font-bold font-display">{{ __('messages.dashboard.campaigns.title') }}</h2>
                        <div class="flex items-center gap-3">
                            @if ($can['campaigns'])
                                <a href="{{ route('campaigns.index') }}" class="text-xs text-primary-700">{{ __('messages.dashboard.campaigns.link') }} ←</a>
                            @endif
                            @if ($can['leads'])
                                <a href="{{ route('leads.index', ['tab' => 'campaigns']) }}" class="text-xs text-primary-700">{{ __('messages.dashboard.campaigns.results') }} ←</a>
                            @endif
                        </div>
                    </div>
                    @if ($data['campaigns'] === [])
                        <p class="px-6 pb-4 text-sm text-muted">{{ __('messages.dashboard.campaigns.empty') }}</p>
                    @else
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('messages.dashboard.campaigns.campaign') }}</th>
                                    <th scope="col">{{ __('messages.dashboard.campaigns.leads') }}</th>
                                    <th scope="col">{{ __('messages.dashboard.campaigns.applied') }}</th>
                                    <th scope="col">{{ __('messages.dashboard.campaigns.enrolled') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($data['campaigns'] as $row)
                                    <tr>
                                        <td class="whitespace-nowrap">
                                            @if ($can['campaigns'])
                                                <a href="{{ route('campaigns.show', $row['id']) }}" class="hover:underline">{{ $row['name'] }}</a>
                                            @else
                                                {{ $row['name'] }}
                                            @endif
                                        </td>
                                        <td class="tabular-nums font-display">{{ Number::format($row['leads']) }}</td>
                                        <td class="tabular-nums font-display">{{ Number::format($row['applied']) }}</td>
                                        <td class="tabular-nums font-display">{{ Number::format($row['enrolled']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    <p class="px-6 py-3 text-xs text-muted">{{ __('m01m02.dash.campaign_attribution') }}</p>
                </section>
                @endif

                {{-- جودة التشغيل --}}
                @if ($show['quality'])
                @php $q = $data['quality']; @endphp
                <section class="sf-card p-6" aria-labelledby="sf-quality-title">
                    <div class="flex items-center justify-between gap-3">
                        <h2 id="sf-quality-title" class="text-lg font-bold font-display">{{ __('m01m02.dash.quality.title') }}</h2>
                        <div class="flex items-center gap-3">
                            <a href="{{ route('leads.index', ['tab' => 'followups']) }}" class="text-xs text-primary-700">{{ __('m01m02.dash.quality.followups') }} ←</a>
                            @if ($can['reports'])
                                <a href="{{ route('reports.index', ['tab' => 'team']) }}" class="text-xs text-primary-700">{{ __('m01m02.dash.quality.team_report') }} ←</a>
                            @endif
                        </div>
                    </div>
                    <dl class="mt-4 grid grid-cols-3 gap-3">
                        <div class="rounded-xl bg-background px-3 py-4">
                            <dt class="text-xs text-muted">{{ __('m01m02.dash.quality.due') }}</dt>
                            <dd class="mt-1 text-2xl font-bold font-display tabular-nums">{{ Number::format($q['due_tasks']) }}</dd>
                            <dd class="mt-1 text-xs text-muted">{{ __('m01m02.dash.quality.due_hint') }}</dd>
                        </div>
                        <div class="rounded-xl bg-background px-3 py-4">
                            <dt class="text-xs text-muted">{{ __('m01m02.dash.quality.complete') }}</dt>
                            <dd class="mt-1 text-2xl font-bold font-display tabular-nums">{{ $q['complete_percent'] === null ? '—' : Number::format($q['complete_percent']) . '٪' }}</dd>
                            <dd class="mt-1 text-xs text-muted">{{ $q['period_total'] ? __('m01m02.dash.quality.complete_hint', ['complete' => Number::format($q['complete']), 'total' => Number::format($q['period_total'])]) : __('m01m02.dash.quality.complete_none') }}</dd>
                        </div>
                        <div class="rounded-xl bg-background px-3 py-4" title="{{ __('m01m02.dash.quality.first_response_why') }}">
                            <dt class="text-xs text-muted">{{ __('m01m02.dash.quality.first_response') }}</dt>
                            <dd class="mt-1 text-base font-bold font-display leading-snug">{{ __('m01m02.dash.quality.first_response_pending') }}</dd>
                        </div>
                    </dl>
                </section>
                @endif
            </div>
            @endif
        </div>
    </div>
</x-app-layout>
