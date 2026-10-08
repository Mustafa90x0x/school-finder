@php
/* T3 التقييم والمقابلة (لوحة التصميم ص 18): بطاقة لكل مكوّن مُفعَّل أو سجلّ قائم، بإجراءاته وأسباب منعها. */
use App\Services\M04\AdmissionState;

$blocks = AdmissionState::assessmentBlocks($application);
$names = ['book' => __('m04.actions.book'), 'rebook' => __('m04.actions.rebook'), 'attend' => __('m04.actions.attend'), 'result' => __('m04.actions.result'), 'approve' => __('m04.actions.approve_result')];
$pending = AdmissionState::stepsWithoutResult($application);
$next = AdmissionState::next($application);
$nextTab = AdmissionState::stage($application) === 'in_eval' ? null : (in_array(AdmissionState::stage($application), ['ready_for_decision'], true) ? 'decision' : 'documents');
@endphp
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_26.5rem] gap-4 items-start">
    <div class="space-y-4">
        @forelse ($blocks as $b)
            @php
                $r = $b['record'];
                $appt = AdmissionState::appointmentState($r);
                $acts = AdmissionState::assessmentActions($r, $application, $canWrite);
                $badge = '<span class="sf-badge badge-'.AdmissionState::APPOINTMENT_COLORS[$appt].'">'.e(__('m04.appointment.'.$appt)).'</span>';
                $blockSub = __('m04.component_sub.'.$b['kind']);
                $blockSub = str_starts_with($blockSub, 'm04.') ? __('m04.component_sub.default') : $blockSub;
            @endphp
            <section class="sf-card">
                @include('applications.file._card_open', ['title' => AdmissionState::componentLabel($b['kind']), 'sub' => $blockSub, 'actionHtml' => $badge])
                <div class="px-5 py-3">
                    <dl>
                        @include('applications.file._kv', ['k' => __('m04.file.a_when'), 'v' => e($r?->scheduled_at?->translatedFormat('j F Y · H:i') ?? '—')])
                        @include('applications.file._kv', ['k' => __('m04.file.a_who'), 'v' => e($r?->interviewer?->name ?? '—')])
                        @if ($r?->location)
                            @include('applications.file._kv', ['k' => __('m04.file.a_place'), 'v' => e($r->location)])
                        @endif
                        @if ($r?->attended_at || $r?->result === 'no_show')
                            @include('applications.file._kv', ['k' => __('m04.file.a_attendance'), 'v' => e($r->result === 'no_show' ? __('m04.appointment.no_show') : __('m04.file.a_attended', ['time' => $r->attended_at->format('H:i')]))])
                        @endif
                        @include('applications.file._kv', ['k' => __('m04.file.a_result'), 'v' => $r?->outcome ? e($r->outcome) : '<span class="text-muted">'.e(__('m04.assess_queue.no_result')).'</span>'])
                        @if ($r?->recommendation)
                            @include('applications.file._kv', ['k' => __('m04.file.a_recommendation'), 'v' => e(__('m04.recommendation.'.$r->recommendation))])
                        @endif
                        @if ($r?->outcome_approved_at)
                            @include('applications.file._kv', ['k' => __('m04.file.a_approved'), 'v' => e(($r->outcomeApprover?->name ?? '—').' · '.$r->outcome_approved_at->translatedFormat('j F H:i'))])
                        @endif
                    </dl>
                    @if ($r?->internal_note)
                        <div class="mt-3 rounded-xl border border-line bg-background/60 px-4 py-3">
                            <div class="text-xs text-muted">{{ __('m04.file.a_internal') }}</div>
                            <div class="mt-1 text-sm">{{ $r->internal_note }}</div>
                        </div>
                    @endif
                    <div class="mt-3 flex flex-wrap gap-2">
                        @include('applications.m04._action', ['name' => $names['book'], 'state' => $acts['book'], 'primary' => true,
                            'dialog' => ['kind' => 'schedule', 'value' => $b['kind'], 'action' => route('applications.m04.assessments.schedule', $application), 'title' => $names['book'].' — '.AdmissionState::componentLabel($b['kind'])]])
                        @if ($r)
                            @include('applications.m04._action', ['name' => $names['rebook'], 'state' => $acts['rebook'],
                                'dialog' => ['kind' => 'reschedule', 'location' => $r->location, 'action' => route('applications.m04.assessments.reschedule', [$application, $r]), 'title' => $names['rebook'].' — '.AdmissionState::componentLabel($r->kind)]])
                            @include('applications.m04._action', ['name' => $names['attend'], 'state' => $acts['attend'],
                                'dialog' => ['kind' => 'attendance', 'action' => route('applications.m04.assessments.attendance', [$application, $r]), 'title' => $names['attend'].' — '.AdmissionState::componentLabel($r->kind)]])
                            @include('applications.m04._action', ['name' => $names['result'], 'state' => $acts['result'],
                                'dialog' => ['kind' => 'result', 'action' => route('applications.m04.assessments.result', [$application, $r]), 'title' => $names['result'].' — '.AdmissionState::componentLabel($r->kind)]])
                            @include('applications.m04._action', ['name' => $names['approve'], 'state' => $acts['approve'],
                                'post' => route('applications.m04.assessments.approve', [$application, $r])])
                        @else
                            @foreach (['rebook', 'attend', 'result', 'approve'] as $k)
                                @include('applications.m04._action', ['name' => $names[$k], 'state' => $acts[$k]])
                            @endforeach
                        @endif
                    </div>
                    @include('applications.m04._blocked', ['line' => AdmissionState::blockedLine(array_intersect_key($acts, $names), $names)])
                </div>
            </section>
        @empty
            <section class="sf-card">
                <x-state-empty icon="calendar" :title="__('m04.file.a_empty_title')" :hint="__('m04.file.a_empty_hint')" />
            </section>
        @endforelse
    </div>

    <div class="space-y-4">
        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.impact_title')])
            <div class="px-5 py-4 space-y-3">
                <p class="text-xs text-muted leading-relaxed">{{ __('m04.file.impact_note') }}</p>
                <div class="font-semibold {{ $pending ? 'text-amber-800' : 'text-ink' }}">
                    {{ $pending ? trans_choice('m04.file.impact_pending', $pending, ['count' => $pending]) : __('m04.file.impact_all_done') }}
                </div>
            </div>
        </section>
        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.guardian_title')])
            <div class="px-5 py-4 space-y-3 text-xs text-muted leading-relaxed">
                <p>{{ __('m04.file.guardian_quote') }}</p>
                <p>{{ __('m04.file.guardian_note') }}</p>
            </div>
        </section>
        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.next_title')])
            <div class="px-5 py-4 space-y-3">
                <div class="font-semibold text-ink">{{ $next ?? __('m04.file.none_next') }}</div>
                <div class="flex flex-wrap gap-2">
                    @if (AdmissionState::stage($application) === 'in_eval')
                        @php $send = AdmissionState::assessmentActions(null, $application, $canWrite)['send']; @endphp
                        @include('applications.m04._action', ['name' => __('m04.actions.send_decision'), 'state' => $send, 'primary' => true,
                            'post' => route('applications.m04.send_decision', $application)])
                        @include('applications.m04._blocked', ['line' => $send['ok'] ? '' : __('m04.actions.send_decision').': '.$send['why']])
                    @else
                        <a href="{{ route('applications.show', ['application' => $application, 'tab' => $nextTab]) }}" class="sf-btn sf-btn-primary">{{ $nextTab === 'decision' ? __('m04.file.open_decision') : __('m04.file.open_docs') }}</a>
                    @endif
                </div>
            </div>
        </section>
    </div>
</div>
