@php
/* M04 S06 — القرارات (لوحة التصميم ص 22). الصف = طلب بلغ «جاهز للقرار». */
use App\Services\M04\AdmissionState;
use App\Services\M04\DecisionService;

$filterOptions = [
    'branch' => [__('messages.applications.list.f_branch'), $branches->pluck('name', 'id')->all()],
    'grade' => [__('messages.applications.list.f_grade'), $grades->mapWithKeys(fn ($g) => [$g => $g])->all()],
    'assignee' => [__('messages.applications.list.f_assignee'), ['none' => __('messages.applications.list.unassigned')] + $team->pluck('name', 'id')->all()],
];
$names = ['accept' => __('m04.actions.accept'), 'waitlist' => __('m04.actions.waitlist'), 'reject' => __('m04.actions.reject_decision'), 'revise' => __('m04.actions.revise')];
$appService = app(\App\Services\ApplicationService::class);
@endphp
<x-m04.queue :active-tab="$activeTab" :counts="$counts" :can-export="$canExport" :filters="$filters" :filter-options="$filterOptions"
    :view-keys="\App\Services\M04\AdmissionQueueService::DECISION_VIEWS" :view-labels="__('m04.decisions_queue.views')" :view-counts="$viewCounts" :current-view="$view"
    :count-text="trans_choice('m04.list.count_apps', $rows->total(), ['count' => $rows->total()])" :has-filters="$hasFilters" :team="$team">
    <section class="sf-card overflow-hidden" aria-label="{{ __('messages.applications.tabs.decisions') }}">
        @if ($rows->isEmpty())
            <x-state-empty icon="check" :title="__('m04.decisions_queue.empty_title')" :hint="__('m04.decisions_queue.empty_hint')" />
        @else
            <div class="overflow-x-auto">
                <table class="sf-table w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-start">{{ __('m04.list.col_reference') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.list.col_student') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.decisions_queue.col_branch_grade') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.decisions_queue.col_requirements') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.decisions_queue.col_seats') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.decisions_queue.col_exceptions') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.decisions_queue.col_decision') }}</th>
                        </tr>
                    </thead>
                    @foreach ($rows as $a)
                        @php
                            $gap = AdmissionState::requirementsGap($a);
                            $available = AdmissionState::availableSeats($a);
                            $hold = AdmissionState::holdState($a);
                            $seats = match (true) {
                                $hold === 'active' => __('m04.decisions_queue.seats_held', ['date' => $a->seat_hold_until->translatedFormat('j F')]),
                                $available === null => __('m04.decisions_queue.seats_no_capacity'),
                                default => trans_choice('m04.decisions_queue.seats_available', max(0, $available), ['count' => max(0, $available)]),
                            };
                            $exc = $a->exceptionRecords->first();
                            $excText = $exc ? __('m04.exception.'.$exc->kind) : (($available !== null && $available <= 0 && $hold !== 'active') ? __('m04.decisions_queue.no_seats') : null);
                            $current = DecisionService::history($a)->first();
                            $decision = AdmissionState::decisionCell($a);
                            $acts = AdmissionState::decisionActions($a, $canWrite, $appService->acceptBlockedByMissingInterview($a));
                        @endphp
                        <tbody class="border-b border-line">
                            <tr class="[&>td]:border-b-0">
                                <td class="whitespace-nowrap"><a href="{{ route('applications.show', ['application' => $a, 'tab' => 'decision']) }}" class="font-semibold text-primary-700 underline underline-offset-2" dir="ltr">{{ $a->reference }}</a></td>
                                <td class="font-semibold text-ink">{{ $a->full_name }}</td>
                                <td><div>{{ $a->grade ?: '—' }}</div><div class="text-xs text-muted">{{ $a->branch?->name }}</div></td>
                                <td>
                                    @include('applications.m04._badge', ['label' => $gap ? __('m04.decisions_queue.incomplete') : __('m04.decisions_queue.complete'), 'color' => $gap ? 'amber' : 'green'])
                                    <div class="mt-0.5 text-xs text-muted">{{ $gap ?? __('m04.gaps.none') }}</div>
                                </td>
                                <td class="text-xs">{{ $seats }}</td>
                                <td class="text-xs {{ $excText ? 'text-amber-800' : 'text-muted' }}">{{ $excText ?? '—' }}</td>
                                <td>
                                    @if ($decision)
                                        @include('applications.m04._badge', $decision)
                                        @if ($current)
                                            <div class="mt-0.5 text-xs text-muted">{{ __('m04.file.version_n', ['n' => $current->version]) }}</div>
                                            <div class="text-xs text-muted">{{ ($current->decider?->name ?? '—').' · '.$current->decided_at?->translatedFormat('j F Y · H:i') }}</div>
                                            @if ($current->reason)<div class="text-xs text-muted">{{ $current->reason }}</div>@endif
                                        @endif
                                    @else
                                        @include('applications.m04._badge', ['label' => __('m04.decision.none_short'), 'color' => 'gray'])
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td colspan="7" class="!pt-0">
                                    <div class="flex flex-wrap gap-2">
                                        @foreach (['accept', 'waitlist', 'reject'] as $type)
                                            @include('applications.m04._action', ['name' => $names[$type], 'state' => $acts[$type], 'primary' => $type === 'accept',
                                                'dialog' => ['kind' => 'decision', 'value' => $type, 'action' => route('applications.m04.decisions.issue', $a), 'title' => $names[$type].' — '.$a->full_name.' · '.$a->reference]])
                                        @endforeach
                                        @include('applications.m04._action', ['name' => $names['revise'], 'state' => $acts['revise'],
                                            'dialog' => ['kind' => 'revise', 'value' => $a->decision_type, 'action' => route('applications.m04.decisions.revise', $a), 'title' => $names['revise'].' — '.$a->reference]])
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
        <p class="px-4 pb-4 text-xs text-muted">{{ __('m04.decisions_queue.note') }}</p>
    </section>
</x-m04.queue>
