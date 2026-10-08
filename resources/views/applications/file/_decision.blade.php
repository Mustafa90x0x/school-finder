@php
/* T4 القرار والتسجيل (لوحة التصميم ص 19): القرار وإصداراته · الحجز والتسجيل · أثر السعة · الاستثناءات · التدقيق. */
use App\Services\M04\AdmissionState;
use App\Services\M04\DecisionService;

$history = DecisionService::history($application);
$current = $history->first();
$decision = AdmissionState::decisionCell($application);
$dActs = AdmissionState::decisionActions($application, $canWrite, $acceptBlocked);
$dNames = ['accept' => __('m04.actions.accept'), 'waitlist' => __('m04.actions.waitlist'), 'reject' => __('m04.actions.reject_decision'), 'revise' => __('m04.actions.revise')];
$hold = AdmissionState::holdState($application);
$enr = AdmissionState::enrollmentState($application);
$eActs = AdmissionState::enrollmentActions($application, $canWrite);
$eNames = ['hold' => __('m04.actions.hold'), 'extend' => __('m04.actions.extend'), 'release' => __('m04.actions.release'), 'enroll' => __('m04.actions.enroll'), 'exception' => __('m04.actions.exception')];
$holdNo = AdmissionState::holdNumber($application);
$ends = AdmissionState::holdEnds($application);
$seats = AdmissionState::seatsConsumed($application);
$fmt = fn ($at) => $at?->translatedFormat('j F Y · H:i');
$excOptions = collect(AdmissionState::exceptionKinds($application))->map(fn ($k) => ['value' => $k, 'label' => __('m04.exception.'.$k)])->values()->all();
@endphp
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_26.5rem] gap-4 items-start">
    <div class="space-y-4">
        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.decision_title'), 'sub' => __('m04.file.decision_sub')])
            <div class="px-5 py-3">
                <dl>
                    @include('applications.file._kv', ['k' => __('m04.file.d_decision'), 'v' => $decision ? '<span class="sf-badge badge-'.$decision['color'].'">'.e($decision['label']).'</span>' : '<span class="sf-badge badge-gray">'.e(__('m04.decision.none_short')).'</span>'])
                    @include('applications.file._kv', ['k' => __('m04.file.d_version'), 'v' => $current ? e(__('m04.file.version_n', ['n' => $current->version])) : '—'])
                    @include('applications.file._kv', ['k' => __('m04.file.d_reason'), 'v' => e($current?->reason ?? ($current ? __('m04.file.d_legacy') : '—'))])
                    @include('applications.file._kv', ['k' => __('m04.file.d_by'), 'v' => $current ? e(($current->decider?->name ?? '—').' · '.$fmt($current->decided_at)) : '—'])
                    @include('applications.file._kv', ['k' => __('m04.file.d_terms'), 'v' => e(__('m04.file.d_terms_value'))])
                    @include('applications.file._kv', ['k' => __('m04.file.d_valid'), 'v' => e($current?->offer_valid_until?->translatedFormat('j F Y') ?? '—')])
                    @include('applications.file._kv', ['k' => __('m04.file.d_reply'), 'v' => e($current?->guardian_response ? __('m04.guardian_response.'.$current->guardian_response).' · '.$fmt($current->guardian_responded_at) : ($current ? __('m04.file.d_reply_none') : '—'))])
                </dl>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach (['accept', 'waitlist', 'reject'] as $type)
                        @include('applications.m04._action', ['name' => $dNames[$type], 'state' => $dActs[$type], 'primary' => $type === 'accept',
                            'dialog' => ['kind' => 'decision', 'value' => $type, 'action' => route('applications.m04.decisions.issue', $application), 'title' => $dNames[$type]]])
                    @endforeach
                    @include('applications.m04._action', ['name' => $dNames['revise'], 'state' => $dActs['revise'],
                        'dialog' => ['kind' => 'revise', 'value' => $application->decision_type, 'action' => route('applications.m04.decisions.revise', $application), 'title' => $dNames['revise']]])
                </div>
                @include('applications.m04._blocked', ['line' => AdmissionState::blockedLine($dActs, $dNames)])
                @if ($history->count() > 1)
                    <div class="mt-3 rounded-xl bg-background/60 px-4 py-3">
                        <div class="text-xs text-muted">{{ __('m04.file.d_history') }}</div>
                        <ul class="mt-2 space-y-1.5 text-xs">
                            @foreach ($history->slice(1) as $v)
                                <li class="flex flex-wrap justify-between gap-2">
                                    <span class="font-semibold">{{ __('m04.file.version_n', ['n' => $v->version]) }} · {{ __('m04.decision.'.$v->decision_type) }}</span>
                                    <span class="text-muted">{{ $v->reason ?? __('m04.file.d_legacy') }} — {{ $v->decider?->name ?? '—' }} · {{ $fmt($v->decided_at) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <p class="mt-3 text-xs text-muted leading-relaxed">{{ __('m04.file.d_note') }}</p>
            </div>
        </section>

        <section class="sf-card">
            @php
                $holdsLink = $canSeats
                    ? '<a class="sf-btn sf-btn-secondary" href="'.e(route('seats.index', ['tab' => 'reservations'])).'">'.e(__('m04.file.seat_holds')).'</a>'
                    : '<button type="button" class="sf-btn sf-btn-secondary" disabled title="'.e(__('m04.why.no_seats_permission')).'">'.e(__('m04.file.seat_holds')).'</button>';
            @endphp
            @include('applications.file._card_open', ['title' => __('m04.file.enroll_title'), 'sub' => null, 'actionHtml' => $holdsLink])
            <div class="px-5 py-3">
                <dl>
                    @include('applications.file._kv', ['k' => __('m04.file.e_hold'), 'v' => '<span class="sf-badge badge-'.AdmissionState::HOLD_COLORS[$hold].'">'.e(__('m04.hold.'.$hold)).'</span>'])
                    @include('applications.file._kv', ['k' => __('m04.file.e_hold_no'), 'v' => $holdNo && \App\Services\PermissionScopeService::canViewModule(auth()->user(), 'M05')
                        ? '<a class="bidi-ltr text-primary-700 underline underline-offset-2" href="'.e(AdmissionState::holdUrl($application)).'" title="'.e(__('m04.enroll_queue.open_hold')).'">'.e($holdNo).'</a>'
                        : '<span class="bidi-ltr">'.e($holdNo ?? '—').'</span>'])
                    @include('applications.file._kv', ['k' => __('m04.file.e_scope'), 'v' => e(collect([$application->branch?->name, $application->grade, $application->academicYear?->name])->filter()->implode(' · '))])
                    @include('applications.file._kv', ['k' => __('m04.file.e_hold_ends'), 'v' => e(in_array($hold, ['active', 'expired'], true) && $ends ? $ends->translatedFormat('j F Y') : '—')])
                    @include('applications.file._kv', ['k' => __('m04.file.e_enrollment'), 'v' => '<span class="sf-badge badge-'.AdmissionState::ENROLLMENT_COLORS[$enr].'">'.e(__('m04.enrollment.'.$enr)).'</span>'])
                    @include('applications.file._kv', ['k' => __('m04.file.e_number'), 'v' => $application->registration_number
                        ? '<span class="bidi-ltr">'.e($application->registration_number).'</span>'.($application->registered_at ? ' · '.e($application->registered_at->translatedFormat('j F')) : '')
                        : e(__('m04.file.e_number_pending'))])
                    @include('applications.file._kv', ['k' => __('m04.file.e_requirements'), 'v' => e(__('m04.file.e_requirements_value'))])
                    @include('applications.file._kv', ['k' => __('m04.file.e_fees'), 'v' => e(__('m04.file.e_fees_value'))])
                </dl>
                <div class="mt-3 flex flex-wrap gap-2">
                    @include('applications.m04._action', ['name' => $eNames['hold'], 'state' => $eActs['hold'], 'post' => route('applications.m04.hold', $application)])
                    @include('applications.m04._action', ['name' => $eNames['extend'], 'state' => $eActs['extend'],
                        'dialog' => ['kind' => 'extend', 'min' => $ends?->copy()->addDay()->toDateString(), 'action' => route('applications.m04.hold.extend', $application), 'title' => $eNames['extend']]])
                    @include('applications.m04._action', ['name' => $eNames['release'], 'state' => $eActs['release'],
                        'dialog' => ['kind' => 'release', 'action' => route('applications.m04.hold.release', $application), 'title' => $eNames['release']]])
                    @include('applications.m04._action', ['name' => $eNames['enroll'], 'state' => $eActs['enroll'], 'primary' => true,
                        'dialog' => ['kind' => 'enroll', 'action' => route('applications.m04.enroll', $application), 'title' => $eNames['enroll']]])
                    @include('applications.m04._action', ['name' => $eNames['exception'], 'state' => $eActs['exception'],
                        'dialog' => ['kind' => 'exception', 'options' => $excOptions, 'action' => route('applications.m04.exceptions', $application), 'title' => $eNames['exception']]])
                </div>
                @include('applications.m04._blocked', ['line' => AdmissionState::blockedLine($eActs, $eNames)])
                <p class="mt-3 text-xs text-muted leading-relaxed">{{ __('m04.file.e_note') }}</p>
            </div>
        </section>
    </div>

    <div class="space-y-4">
        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.capacity_title'), 'sub' => null, 'actionHtml' => null])
            <div class="px-5 py-4 space-y-3">
                <div class="flex items-baseline gap-3">
                    <span class="text-4xl font-bold font-display {{ $seats ? 'text-primary-700' : 'text-muted' }}">{{ $seats }}</span>
                    <span class="text-xs text-muted">{{ $seats ? __('m04.file.capacity_one') : __('m04.file.capacity_none') }}</span>
                </div>
                <p class="text-xs text-muted leading-relaxed">{{ __('m04.file.capacity_note') }}</p>
                <div class="flex">
                    @if ($canSeats)
                        <a href="{{ route('seats.index') }}" class="sf-btn sf-btn-secondary">{{ __('m04.file.seats_matrix') }}</a>
                    @else
                        <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('m04.why.no_seats_permission') }}">{{ __('m04.file.seats_matrix') }}</button>
                    @endif
                </div>
            </div>
        </section>
        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.exceptions_title'), 'sub' => null, 'actionHtml' => null])
            <div class="px-5 py-4 space-y-3">
                <p class="text-xs text-muted leading-relaxed">{{ __('m04.file.exceptions_note') }}</p>
                @foreach ($application->exceptionRecords as $x)
                    <div class="rounded-xl border border-line px-3 py-2 text-xs">
                        <div class="font-semibold">{{ __('m04.exception.'.$x->kind) }} · {{ $fmt($x->recorded_at) }}</div>
                        <div class="text-muted">{{ $x->reason }} — {{ $x->recorder?->name ?? '—' }}</div>
                        <div class="text-muted">{{ __('m04.exception_effect.'.($x->effect ?? 'recorded')) }}</div>
                        @if ($x->kind === 'enrollment_cancelled')
                            <div class="text-muted">{{ __('m04.file.exceptions_pending_rule') }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.audit_title'), 'sub' => null, 'actionHtml' => null])
            <div class="px-5 py-4 space-y-3">
                <p class="text-xs text-muted leading-relaxed">{{ __('m04.file.audit_note') }}</p>
                <div class="flex">
                    <a href="{{ route('applications.show', ['application' => $application, 'tab' => 'activity']) }}" class="sf-btn sf-btn-secondary">{{ __('m04.file.open_activity') }}</a>
                </div>
            </div>
        </section>
    </div>
</div>
