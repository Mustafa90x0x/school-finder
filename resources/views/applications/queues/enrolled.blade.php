@php
/* M04 S07 — التسجيل (لوحة التصميم ص 23). الصف = طلب بقرار قبول: العرض · الحجز · التسجيل · أثر السعة. */
use App\Services\M04\AdmissionState;
use App\Services\M04\DecisionService;

$filterOptions = [
    'branch' => [__('messages.applications.list.f_branch'), $branches->pluck('name', 'id')->all()],
    'grade' => [__('messages.applications.list.f_grade'), $grades->mapWithKeys(fn ($g) => [$g => $g])->all()],
    'assignee' => [__('messages.applications.list.f_assignee'), ['none' => __('messages.applications.list.unassigned')] + $team->pluck('name', 'id')->all()],
];
$canSeats = \App\Services\PermissionScopeService::canViewModule(auth()->user(), 'M05');
$names = ['hold' => __('m04.actions.hold'), 'extend' => __('m04.actions.extend'), 'release' => __('m04.actions.release'), 'enroll' => __('m04.actions.enroll'), 'exception' => __('m04.actions.exception')];
@endphp
<x-m04.queue :active-tab="$activeTab" :counts="$counts" :can-export="$canExport" :filters="$filters" :filter-options="$filterOptions"
    :view-keys="\App\Services\M04\AdmissionQueueService::ENROLL_VIEWS" :view-labels="__('m04.enroll_queue.views')" :view-counts="$viewCounts" :current-view="$view"
    :count-text="trans_choice('m04.list.count_enroll', $rows->total(), ['count' => $rows->total()])" :has-filters="$hasFilters" :team="$team">
    <section class="sf-card overflow-hidden" aria-label="{{ __('messages.applications.tabs.enrolled') }}">
        @if ($rows->isEmpty())
            <x-state-empty icon="check-badge" :title="__('m04.enroll_queue.empty_title')" :hint="__('m04.enroll_queue.empty_hint')" />
        @else
            <div class="overflow-x-auto">
                <table class="sf-table w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-start">{{ __('m04.list.col_reference') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.list.col_student') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.enroll_queue.col_branch_grade') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.enroll_queue.col_offer') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.enroll_queue.col_hold') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.enroll_queue.col_enrollment') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.enroll_queue.col_capacity') }}</th>
                        </tr>
                    </thead>
                    @foreach ($rows as $a)
                        @php
                            $current = DecisionService::history($a)->first();
                            $hold = AdmissionState::holdState($a);
                            $enr = AdmissionState::enrollmentState($a);
                            $ends = AdmissionState::holdEnds($a);
                            $seat = AdmissionState::seatsConsumed($a);
                            $acts = AdmissionState::enrollmentActions($a, $canWrite);
                            $excOptions = collect(AdmissionState::exceptionKinds($a))->map(fn ($k) => ['value' => $k, 'label' => __('m04.exception.'.$k)])->values()->all();
                        @endphp
                        <tbody class="border-b border-line">
                            <tr class="[&>td]:border-b-0">
                                <td class="whitespace-nowrap"><a href="{{ route('applications.show', ['application' => $a, 'tab' => 'decision']) }}" class="font-semibold text-primary-700 underline underline-offset-2" dir="ltr">{{ $a->reference }}</a></td>
                                <td class="font-semibold text-ink">{{ $a->full_name }}</td>
                                <td><div>{{ $a->grade ?: '—' }}</div><div class="text-xs text-muted">{{ $a->branch?->name }}</div></td>
                                <td>
                                    <div class="text-xs">{{ $current?->offer_valid_until ? __('m04.enroll_queue.offer_until', ['date' => $current->offer_valid_until->translatedFormat('j F Y')]) : '—' }}</div>
                                    <div class="text-xs text-muted">{{ $current?->guardian_response ? __('m04.guardian_response.'.$current->guardian_response).' · '.$current->guardian_responded_at?->translatedFormat('j F H:i') : __('m04.file.d_reply_none') }}</div>
                                </td>
                                <td>
                                    @include('applications.m04._badge', ['label' => __('m04.hold.'.$hold), 'color' => AdmissionState::HOLD_COLORS[$hold]])
                                    @if ($holdNo = AdmissionState::holdNumber($a))<div class="mt-0.5 text-xs bidi-ltr">@if ($canSeats)<a href="{{ AdmissionState::holdUrl($a) }}" class="text-muted underline underline-offset-2 hover:text-primary-700" title="{{ __('m04.enroll_queue.open_hold') }}">{{ $holdNo }}</a>@else<span class="text-muted">{{ $holdNo }}</span>@endif</div>@endif
                                    @if ($ends && in_array($hold, ['active', 'expired'], true))<div class="text-xs text-muted">{{ $ends->translatedFormat('j F Y') }}</div>@endif
                                </td>
                                <td>
                                    @include('applications.m04._badge', ['label' => __('m04.enrollment.'.$enr), 'color' => AdmissionState::ENROLLMENT_COLORS[$enr]])
                                    @if ($a->registration_number)<div class="mt-0.5 text-xs text-muted"><span class="bidi-ltr">{{ $a->registration_number }}</span>{{ $a->registered_at ? ' · '.$a->registered_at->translatedFormat('j F') : '' }}</div>@endif
                                </td>
                                <td class="text-xs {{ $seat ? '' : 'text-muted' }}">{{ $seat ? __('m04.enroll_queue.one_seat') : __('m04.enroll_queue.no_seat') }}</td>
                            </tr>
                            <tr>
                                <td colspan="7" class="!pt-0">
                                    <div class="flex flex-wrap gap-2">
                                        @include('applications.m04._action', ['name' => $names['hold'], 'state' => $acts['hold'], 'post' => route('applications.m04.hold', $a)])
                                        @include('applications.m04._action', ['name' => $names['extend'], 'state' => $acts['extend'],
                                            'dialog' => ['kind' => 'extend', 'min' => $ends?->copy()->addDay()->toDateString(), 'action' => route('applications.m04.hold.extend', $a), 'title' => $names['extend'].' — '.$a->reference]])
                                        @include('applications.m04._action', ['name' => $names['release'], 'state' => $acts['release'],
                                            'dialog' => ['kind' => 'release', 'action' => route('applications.m04.hold.release', $a), 'title' => $names['release'].' — '.$a->reference]])
                                        @include('applications.m04._action', ['name' => $names['enroll'], 'state' => $acts['enroll'], 'primary' => true,
                                            'dialog' => ['kind' => 'enroll', 'action' => route('applications.m04.enroll', $a), 'title' => $names['enroll'].' — '.$a->full_name]])
                                        @include('applications.m04._action', ['name' => $names['exception'], 'state' => $acts['exception'],
                                            'dialog' => ['kind' => 'exception', 'options' => $excOptions, 'action' => route('applications.m04.exceptions', $a), 'title' => $names['exception'].' — '.$a->reference]])
                                    </div>
                                    @include('applications.m04._blocked', ['line' => AdmissionState::blockedLine($acts, $names)])
                                </td>
                            </tr>
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
        @include('applications.m04._pager', ['paginator' => $rows])
        <p class="px-4 pb-4 text-xs text-muted">{{ __('m04.enroll_queue.note') }}</p>
    </section>

    <section class="sf-card px-5 py-4 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-lg font-semibold font-display">{{ __('m04.enroll_queue.capacity_title') }}</h2>
            <p class="mt-1 text-xs text-muted max-w-xl">{{ __('m04.enroll_queue.capacity_note') }}</p>
        </div>
        <div class="flex items-end gap-8 text-center">
            <div><div class="text-2xl font-bold font-display">{{ $totals['holds'] }}</div><div class="text-xs text-muted">{{ __('m04.enroll_queue.c_holds') }}</div></div>
            <div><div class="text-2xl font-bold font-display">{{ $totals['enrolled'] }}</div><div class="text-xs text-muted">{{ __('m04.enroll_queue.c_enrolled') }}</div></div>
            <div><div class="text-2xl font-bold font-display text-primary-700">{{ $totals['seats'] }}</div><div class="text-xs text-muted">{{ __('m04.enroll_queue.c_seats') }}</div></div>
        </div>
    </section>
</x-m04.queue>
