@php
/* M04 S04 — مراجعة المستندات (لوحة التصميم ص 20). الصف = مستند طلب. */
use App\Services\M04\AdmissionState;

$filterOptions = [
    'branch' => [__('messages.applications.list.f_branch'), $branches->pluck('name', 'id')->all()],
    'grade' => [__('messages.applications.list.f_grade'), $grades->mapWithKeys(fn ($g) => [$g => $g])->all()],
    'assignee' => [__('messages.applications.list.f_assignee'), ['none' => __('messages.applications.list.unassigned')] + $team->pluck('name', 'id')->all()],
    'type' => [__('m04.list.f_type'), collect(config('schoolfinder.application.documents', []))->pluck('name', 'key')->all()],
];
$names = ['view' => __('m04.actions.view'), 'approve' => __('m04.actions.approve'), 'reject' => __('m04.actions.reject'), 'ask' => __('m04.actions.ask')];
$fmt = fn ($at) => $at?->translatedFormat('j F H:i');
$matrix = [
    ['uploaded', 'pending', [$names['view'], $names['approve'], $names['reject']], [[$names['ask'], 'doc_nothing_missing']]],
    ['uploaded', 'approved', [$names['view']], [[$names['approve'], 'doc_already_approved'], [$names['reject'], 'doc_no_pending_version'], [$names['ask'], 'doc_nothing_missing']]],
    ['uploaded', 'rejected', [$names['view'], $names['ask']], [[$names['approve'], 'doc_rejected_waiting'], [$names['reject'], 'doc_no_pending_version']]],
    ['missing', 'none', [$names['ask']], [[$names['view'], 'doc_not_uploaded_preview'], [$names['approve'], 'doc_not_uploaded'], [$names['reject'], 'doc_not_uploaded']]],
];
@endphp
<x-m04.queue :active-tab="$activeTab" :counts="$counts" :can-export="$canExport" :filters="$filters" :filter-options="$filterOptions"
    :view-keys="\App\Services\M04\AdmissionQueueService::DOC_VIEWS" :view-labels="__('m04.docs_queue.views')" :view-counts="$viewCounts" :current-view="$view"
    :count-text="trans_choice('m04.list.count_docs', $rows->total(), ['count' => $rows->total()])" :has-filters="$hasFilters" :team="$team">
    <section class="sf-card overflow-hidden" aria-label="{{ __('messages.applications.tabs.documents') }}">
        @if ($rows->isEmpty())
            <x-state-empty icon="document" :title="__('m04.docs_queue.empty_title')" :hint="__('m04.docs_queue.empty_hint')" />
        @else
            <div class="overflow-x-auto">
                <table class="sf-table w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-start">{{ __('m04.list.col_reference') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.list.col_student') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.docs_queue.col_document') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.docs_queue.col_required') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.docs_queue.col_upload') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.docs_queue.col_review') }}</th>
                            <th scope="col" class="text-start">{{ __('m04.docs_queue.col_owner') }}</th>
                        </tr>
                    </thead>
                    @foreach ($rows as $doc)
                        @php
                            $a = $doc->application;
                            $up = AdmissionState::uploadState($doc);
                            $rev = AdmissionState::reviewState($doc);
                            $acts = AdmissionState::documentActions($doc, $canWrite, $canPreview);
                            $note = $rev === 'rejected' && $doc->rejection_reason ? __('m04.file.rejected_note', ['reason' => $doc->rejection_reason]) : (! $doc->required ? __('m04.docs_queue.optional_note') : null);
                        @endphp
                        <tbody class="border-b border-line">
                            <tr class="[&>td]:border-b-0">
                                <td class="whitespace-nowrap"><a href="{{ route('applications.show', ['application' => $a, 'tab' => 'documents']) }}" class="font-semibold text-primary-700 underline underline-offset-2" dir="ltr">{{ $a->reference }}</a></td>
                                <td class="font-semibold text-ink">{{ $a->full_name }}</td>
                                <td>
                                    <div class="text-ink">{{ $doc->name }}</div>
                                    @if ($note)<div class="text-xs text-muted">{{ $note }}</div>@endif
                                </td>
                                <td><span class="text-xs {{ $doc->required ? 'text-red-800' : 'text-muted' }}">{{ $doc->required ? __('m04.docs_queue.required') : __('m04.docs_queue.optional') }}</span></td>
                                <td>
                                    @include('applications.m04._badge', ['label' => __('m04.upload.'.$up), 'color' => $up === 'uploaded' ? 'blue' : 'gray'])
                                    @if ($up === 'uploaded')<div class="mt-0.5 text-xs text-muted">{{ $fmt($doc->uploaded_at ?? $doc->submitted_at) }}</div>@endif
                                </td>
                                <td>
                                    @if ($rev === 'none')
                                        <span class="text-xs text-muted">{{ __('m04.review.none') }}</span>
                                    @else
                                        @include('applications.m04._badge', ['label' => __('m04.review.'.$rev), 'color' => AdmissionState::REVIEW_COLORS[$rev]])
                                    @endif
                                </td>
                                <td class="text-xs">{{ $a->assignee?->name ?? __('m04.list.unassigned') }}</td>
                            </tr>
                            <tr>
                                <td colspan="7" class="!pt-0">
                                    <div class="flex flex-wrap gap-2">
                                        @include('applications.m04._action', ['name' => $names['view'], 'state' => $acts['view'], 'external' => true, 'href' => route('applications.m04.documents.preview', [$a, $doc])])
                                        @include('applications.m04._action', ['name' => $names['approve'], 'state' => $acts['approve'], 'primary' => true, 'post' => route('applications.m04.documents.approve', [$a, $doc])])
                                        @include('applications.m04._action', ['name' => $names['reject'], 'state' => $acts['reject'],
                                            'dialog' => ['kind' => 'reject', 'action' => route('applications.m04.documents.reject', [$a, $doc]), 'title' => $names['reject'].' — '.$doc->name.' · '.$a->reference]])
                                        @include('applications.m04._action', ['name' => $names['ask'], 'state' => $acts['ask'],
                                            'dialog' => ['kind' => 'ask', 'action' => route('applications.m04.documents.completion', [$a, $doc]), 'title' => $names['ask'].' — '.$doc->name.' · '.$a->reference]])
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
        <p class="px-4 pb-4 text-xs text-muted">{{ __('m04.docs_queue.note') }}</p>
    </section>

    <section class="sf-card overflow-hidden">
        <div class="px-5 py-4 border-b border-line">
            <h2 class="text-lg font-semibold font-display">{{ __('m04.docs_queue.matrix_title') }}</h2>
            <p class="mt-0.5 text-xs text-muted">{{ __('m04.docs_queue.matrix_hint') }}</p>
        </div>
        <table class="sf-table w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-start">{{ __('m04.docs_queue.m_upload') }}</th>
                    <th scope="col" class="text-start">{{ __('m04.docs_queue.m_review') }}</th>
                    <th scope="col" class="text-start">{{ __('m04.docs_queue.m_allowed') }}</th>
                    <th scope="col" class="text-start">{{ __('m04.docs_queue.m_blocked') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($matrix as [$up, $rev, $allowed, $blocked])
                    <tr>
                        <td>@include('applications.m04._badge', ['label' => __('m04.upload.'.$up), 'color' => $up === 'uploaded' ? 'blue' : 'gray'])</td>
                        <td>
                            @if ($rev === 'none')<span class="text-xs text-muted">{{ __('m04.review.none') }}</span>
                            @else @include('applications.m04._badge', ['label' => __('m04.review.'.$rev), 'color' => AdmissionState::REVIEW_COLORS[$rev]]) @endif
                        </td>
                        <td class="text-xs">{{ implode('، ', $allowed) }}</td>
                        <td class="text-xs text-muted">
                            @foreach ($blocked as [$n, $why])<div>{{ $n }}: {{ __('m04.why.'.$why) }}</div>@endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="px-4 py-3 text-xs text-muted">{{ __('m04.docs_queue.matrix_note') }}</p>
    </section>
</x-m04.queue>
