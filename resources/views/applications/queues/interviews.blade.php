@php
/* M04 S05 — التقييمات والمقابلات (لوحة التصميم ص 21). الصف = سجلّ تقييم (أو مكوّن مُفعَّل بانتظار الجدولة). */
use App\Services\M04\AdmissionState;

$catalog = config('m04.assessment.components', []);
$filterOptions = [
    'branch' => [__('messages.applications.list.f_branch'), $branches->pluck('name', 'id')->all()],
    'grade' => [__('messages.applications.list.f_grade'), $grades->mapWithKeys(fn ($g) => [$g => $g])->all()],
    'assignee' => [__('messages.applications.list.f_assignee'), ['none' => __('messages.applications.list.unassigned')] + $team->pluck('name', 'id')->all()],
    'kind' => [__('m04.list.f_kind'), collect($catalog)->mapWithKeys(fn ($k) => [$k => AdmissionState::componentLabel($k)])->all()],
    'assessor' => [__('m04.list.f_assessor'), $team->pluck('name', 'id')->all()],
];
$names = ['book' => __('m04.actions.book'), 'assign' => __('m04.actions.assign_assessor'), 'rebook' => __('m04.actions.rebook'), 'attend' => __('m04.actions.attend'), 'result' => __('m04.actions.result'), 'send' => __('m04.actions.send_decision')];
$enabled = AdmissionState::enabledComponents($organization);
@endphp
<x-m04.queue :active-tab="$activeTab" :counts="$counts" :can-export="$canExport" :filters="$filters" :filter-options="$filterOptions"
    :view-keys="\App\Services\M04\AdmissionQueueService::ASSESS_VIEWS" :view-labels="__('m04.assess_queue.views')" :view-counts="$viewCounts" :current-view="$view"
    :count-text="trans_choice('m04.list.count_records', $rows->total(), ['count' => $rows->total()])" :has-filters="$hasFilters" :team="$team">
    <section class="sf-card overflow-hidden" aria-label="{{ __('messages.applications.tabs.interviews') }}">
        @if ($rows->isEmpty())
            <x-state-empty icon="calendar" :title="__('m04.assess_queue.empty_title')" :hint="__('m04.assess_queue.empty_hint')" />
        @else
            <div class="overflow-x-auto">
                <table class="sf-table w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-start">{{ __('m04.assess_queue.col_app_record') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.list.col_student') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.assess_queue.col_kind') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.assess_queue.col_when') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.assess_queue.col_assessor') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.assess_queue.col_state') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.assess_queue.col_result') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.assess_queue.col_recommendation') }}</th>
                        </tr>
                    </thead>
                    @foreach ($rows as $row)
                        @php
                            $a = $row['application'];
                            $r = $row['record'];
                            $acts = AdmissionState::assessmentActions($r, $a, $canWrite);
                            $acts = ['book' => $acts['book'], 'assign' => $acts['assign'], 'rebook' => $acts['rebook'], 'attend' => $acts['attend'], 'result' => $acts['result'], 'send' => $acts['send']];
                            $label = AdmissionState::componentLabel($row['kind']);
                        @endphp
                        <tbody class="border-b border-line">
                            <tr class="[&>td]:border-b-0">
                                <td class="whitespace-nowrap">
                                    <a href="{{ route('applications.show', ['application' => $a, 'tab' => 'evaluation']) }}" class="font-semibold text-primary-700 underline underline-offset-2" dir="ltr">{{ $a->reference }}</a>
                                    @if ($row['code'])<div class="text-xs text-muted bidi-ltr">{{ $row['code'] }}</div>@endif
                                </td>
                                <td class="font-semibold text-ink">{{ $a->full_name }}</td>
                                <td>{{ $label }}</td>
                                <td class="text-xs {{ $r ? '' : 'text-muted' }}">{{ $r?->scheduled_at?->translatedFormat('j F Y · H:i') ?? __('m04.assess_queue.not_set') }}</td>
                                <td class="text-xs {{ $r?->interviewer ? '' : 'text-muted' }}">{{ $r?->interviewer?->name ?? __('m04.assess_queue.not_assigned') }}</td>
                                <td>@include('applications.m04._badge', ['label' => __('m04.assess_state.'.$row['state']), 'color' => $row['state'] === 'needs_review' ? 'amber' : 'gray'])</td>
                                <td class="text-xs max-w-[12rem]">
                                    <div class="{{ $r?->outcome ? '' : 'text-muted' }}">{{ $r?->outcome ?? ($row['state'] === 'needs_review' ? __('m04.gaps.reschedule') : __('m04.assess_queue.no_result')) }}</div>
                                    @if ($r?->outcome_recorded_at)
                                        <div class="text-muted">{{ __('m04.assess_queue.recorded', ['who' => ($r->outcomeRecorder?->name ?? '—').' · '.$r->outcome_recorded_at->translatedFormat('j F H:i')]) }}</div>
                                    @elseif ($r?->result === 'no_show')
                                        <div class="text-muted">{{ __('m04.appointment.no_show') }}</div>
                                    @endif
                                    @if ($r?->internal_note)
                                        <div class="text-muted">{{ __('m04.assess_queue.private_note', ['note' => $r->internal_note]) }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($r?->recommendation)
                                        @include('applications.m04._badge', ['label' => __('m04.recommendation.'.$r->recommendation), 'color' => 'gray'])
                                    @else
                                        <span class="text-xs text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td colspan="8" class="!pt-0">
                                    <div class="flex flex-wrap gap-2">
                                        @include('applications.m04._action', ['name' => $names['book'], 'state' => $acts['book'], 'primary' => true,
                                            'dialog' => ['kind' => 'schedule', 'value' => $row['kind'], 'action' => route('applications.m04.assessments.schedule', $a), 'title' => $names['book'].' — '.$label.' · '.$a->reference]])
                                        @if ($r)
                                            @include('applications.m04._action', ['name' => $names['assign'], 'state' => $acts['assign'],
                                                'dialog' => ['kind' => 'assessor', 'action' => route('applications.m04.assessments.assessor', [$a, $r]), 'title' => $names['assign'].' — '.$label]])
                                            @include('applications.m04._action', ['name' => $names['rebook'], 'state' => $acts['rebook'],
                                                'dialog' => ['kind' => 'reschedule', 'location' => $r->location, 'action' => route('applications.m04.assessments.reschedule', [$a, $r]), 'title' => $names['rebook'].' — '.$label]])
                                            @include('applications.m04._action', ['name' => $names['attend'], 'state' => $acts['attend'], 'primary' => true,
                                                'dialog' => ['kind' => 'attendance', 'action' => route('applications.m04.assessments.attendance', [$a, $r]), 'title' => $names['attend'].' — '.$label]])
                                            @include('applications.m04._action', ['name' => $names['result'], 'state' => $acts['result'], 'primary' => true,
                                                'dialog' => ['kind' => 'result', 'action' => route('applications.m04.assessments.result', [$a, $r]), 'title' => $names['result'].' — '.$label]])
                                        @else
                                            @foreach (['assign', 'rebook', 'attend', 'result'] as $k)
                                                @include('applications.m04._action', ['name' => $names[$k], 'state' => $acts[$k]])
                                            @endforeach
                                        @endif
                                        @include('applications.m04._action', ['name' => $names['send'], 'state' => $acts['send'], 'post' => route('applications.m04.send_decision', $a)])
                                    </div>
                                    @include('applications.m04._blocked', ['line' => AdmissionState::blockedLine($acts, $names), 'compact' => true,
                                        'anyOk' => collect($acts)->only(array_keys($names))->contains(fn ($x) => $x['ok'])])
                                </td>
                            </tr>
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
        @include('applications.m04._pager', ['paginator' => $rows])
        <p class="px-4 pb-4 text-xs text-muted">{{ __('m04.assess_queue.note') }}</p>
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <section class="sf-card px-5 py-4 space-y-3">
            <h2 class="text-lg font-semibold font-display">{{ __('m04.assess_queue.components_title') }}</h2>
            <div class="flex flex-wrap gap-2">
                @forelse ($enabled as $k)
                    @include('applications.m04._badge', ['label' => AdmissionState::componentLabel($k), 'color' => 'teal'])
                @empty
                    <span class="text-xs text-muted">—</span>
                @endforelse
            </div>
            <div class="text-xs text-muted">{{ __('m04.assess_queue.components_off') }}</div>
            <div class="flex flex-wrap gap-2">
                @foreach (array_diff($catalog, $enabled) as $k)
                    @include('applications.m04._badge', ['label' => AdmissionState::componentLabel($k), 'color' => 'gray'])
                @endforeach
            </div>
            <p class="text-xs text-muted">{{ __('m04.assess_queue.components_note') }}</p>
            <div class="flex">
                @if (\App\Services\PermissionScopeService::canViewModule(auth()->user(), 'M11'))
                    <a href="{{ route('settings.index', ['tab' => 's04']) }}" class="sf-btn sf-btn-secondary">{{ __('m04.assess_queue.policy') }}</a>
                @else
                    <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('m04.why.no_settings_permission') }}">{{ __('m04.assess_queue.policy') }}</button>
                @endif
            </div>
        </section>
        <section class="sf-card px-5 py-4 space-y-2">
            <h2 class="text-lg font-semibold font-display">{{ __('m04.assess_queue.counters_title') }}</h2>
            <dl>
                @include('applications.file._kv', ['k' => __('m04.assess_queue.c_records'), 'v' => e(trans_choice('m04.list.count_records', $rows->total(), ['count' => $rows->total()]))])
                @include('applications.file._kv', ['k' => __('m04.assess_queue.c_waiting'), 'v' => $waiting_apps])
                @include('applications.file._kv', ['k' => __('m04.assess_queue.c_ready'), 'v' => $ready_apps])
            </dl>
            <p class="text-xs text-muted">{{ __('m04.assess_queue.counters_note') }}</p>
            <div class="flex gap-2">
                <a href="{{ route('applications.index') }}" class="sf-btn sf-btn-secondary">{{ __('m04.assess_queue.all_apps') }}</a>
                <a href="{{ route('applications.index', ['tab' => 'decisions']) }}" class="sf-btn sf-btn-secondary">{{ __('m04.assess_queue.decisions') }}</a>
            </div>
        </section>
    </div>
</x-m04.queue>
