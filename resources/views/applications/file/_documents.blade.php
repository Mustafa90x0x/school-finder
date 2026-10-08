@php
/* T2 المستندات (لوحة التصميم ص 17): حالة رفع وحالة مراجعة مستقلتان، وإصدارات بنتيجتها. */
use App\Services\M04\AdmissionState;

$docs = $application->documents;
$required = $docs->filter(fn ($d) => $d->required);
$names = ['view' => __('m04.actions.view'), 'approve' => __('m04.actions.approve'), 'reject' => __('m04.actions.reject'), 'ask' => __('m04.actions.ask')];
$fmt = fn ($at) => $at?->translatedFormat('j F H:i');
$openRequests = $application->completionRequests->whereNull('fulfilled_at')->keyBy('application_document_id');
$lastRequest = $application->completionRequests->first();
$unapproved = $required->filter(fn ($d) => $d->status !== 'approved')->count();
@endphp
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_26.5rem] gap-4 items-start">
    <section class="sf-card">
        @include('applications.file._card_open', [
            'title' => __('m04.file.docs_title'),
            'sub' => __('m04.file.docs_sub', ['scope' => collect([$application->grade, $application->branch?->name, $application->academicYear?->name])->filter()->implode(' · ')]),
        ])
        @if ($docs->isEmpty())
            <x-state-empty icon="document" :hint="__('messages.applications.documents_hint')" />
        @endif
        <ul class="px-5">
            @foreach ($docs as $doc)
                @php
                    $up = AdmissionState::uploadState($doc);
                    $rev = AdmissionState::reviewState($doc);
                    $acts = AdmissionState::documentActions($doc, $canWrite, $canPreview);
                    $note = match (true) {
                        $rev === 'rejected' && $doc->rejection_reason => __('m04.file.rejected_note', ['reason' => $doc->rejection_reason]),
                        isset($openRequests[$doc->id]) => __('m04.file.requested_note', ['date' => $fmt($openRequests[$doc->id]->requested_at)]),
                        ! $doc->required => __('m04.docs_queue.optional_note'),
                        default => null,
                    };
                    $versions = $doc->versions;
                @endphp
                <li class="py-4 border-b border-line last:border-0">
                    <div class="grid grid-cols-[minmax(0,1fr)_3.5rem_7.5rem_6.5rem] items-center gap-4">
                        <div>
                            <div class="font-semibold text-ink">{{ $doc->name }}</div>
                            @if ($note)
                                <div class="text-xs text-muted">{{ $note }}</div>
                            @endif
                        </div>
                        <span class="text-xs {{ $doc->required ? 'text-red-800' : 'text-muted' }}">{{ $doc->required ? __('m04.docs_queue.required') : __('m04.docs_queue.optional') }}</span>
                        <div class="text-center">
                            @include('applications.m04._badge', ['label' => __('m04.upload.'.$up), 'color' => $up === 'uploaded' ? 'blue' : 'gray'])
                            @if ($up === 'uploaded')
                                <div class="mt-0.5 text-xs text-muted">{{ $fmt($doc->uploaded_at ?? $doc->submitted_at) }}</div>
                            @endif
                        </div>
                        <div class="text-end">
                            @include('applications.m04._badge', ['label' => __('m04.review.'.$rev), 'color' => AdmissionState::REVIEW_COLORS[$rev]])
                        </div>
                    </div>

                    @if ($versions->count() > 1 || $versions->contains(fn ($v) => $v->review_status === 'rejected'))
                        <div class="mt-3 rounded-xl bg-background/60 px-4 py-3">
                            <div class="text-xs text-muted">{{ __('m04.file.versions') }}</div>
                            <ul class="mt-2 space-y-2">
                                @foreach ($versions as $v)
                                    <li class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <span class="font-semibold">{{ __('m04.file.version_n', ['n' => $v->version]) }}</span>
                                        <span class="text-muted">{{ $v->uploader ? __('m04.file.version_meta_by', ['date' => $fmt($v->uploaded_at), 'name' => $v->uploader->name]) : __('m04.file.version_meta', ['date' => $fmt($v->uploaded_at)]) }}</span>
                                        <span class="flex items-center gap-1">
                                            @php $vs = ['pending' => 'pending', 'approved' => 'approved', 'rejected' => 'rejected'][$v->review_status] ?? 'none'; @endphp
                                            @include('applications.m04._badge', ['label' => __('m04.review.'.$vs), 'color' => AdmissionState::REVIEW_COLORS[$vs]])
                                            @if ($v->rejection_reason)
                                                <span class="text-muted">— {{ $v->rejection_reason }}</span>
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                            <p class="mt-2 text-xs text-muted">{{ __('m04.file.version_note') }}</p>
                        </div>
                    @endif

                    <div class="mt-3 flex flex-wrap gap-2">
                        @include('applications.m04._action', ['name' => $names['view'], 'state' => $acts['view'], 'external' => true,
                            'href' => route('applications.m04.documents.preview', [$application, $doc])])
                        @include('applications.m04._action', ['name' => $names['approve'], 'state' => $acts['approve'], 'primary' => true,
                            'post' => route('applications.m04.documents.approve', [$application, $doc])])
                        @include('applications.m04._action', ['name' => $names['reject'], 'state' => $acts['reject'],
                            'dialog' => ['kind' => 'reject', 'action' => route('applications.m04.documents.reject', [$application, $doc]), 'title' => $names['reject'].' — '.$doc->name]])
                        @include('applications.m04._action', ['name' => $names['ask'], 'state' => $acts['ask'],
                            'dialog' => ['kind' => 'ask', 'action' => route('applications.m04.documents.completion', [$application, $doc]), 'title' => $names['ask'].' — '.$doc->name]])
                    </div>
                    @include('applications.m04._blocked', ['line' => AdmissionState::blockedLine($acts, $names)])
                </li>
            @endforeach
        </ul>
    </section>

    <div class="space-y-4">
        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.review_title')])
            <div class="px-5 py-3">
                <dl>
                    @include('applications.file._kv', ['k' => __('m04.file.r_uploaded'), 'v' => e(__('m04.file.r_of', ['n' => $required->where('status', '!=', 'missing')->count(), 'total' => $required->count()]))])
                    @include('applications.file._kv', ['k' => __('m04.file.r_approved'), 'v' => $required->where('status', 'approved')->count()])
                    @include('applications.file._kv', ['k' => __('m04.file.r_pending'), 'v' => $docs->where('status', 'submitted')->count()])
                    @include('applications.file._kv', ['k' => __('m04.file.r_replace'), 'v' => $docs->where('status', 'rejected')->count()])
                    @include('applications.file._kv', ['k' => __('m04.file.r_gaps'), 'v' => $unapproved === 0
                        ? '<span class="text-muted">'.e(__('m04.gaps.none')).'</span>'
                        : '<span class="text-amber-800">'.e(trans_choice('m04.file.r_gaps_count', $unapproved, ['count' => $unapproved])).'</span>'])
                </dl>
                <p class="mt-3 text-xs text-muted leading-relaxed">{{ __('m04.file.review_note') }}</p>
            </div>
        </section>

        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.completion_title')])
            <div class="px-5 py-3">
                @if ($lastRequest)
                    <dl>
                        @include('applications.file._kv', ['k' => __('m04.file.completion_last'), 'v' => e($fmt($lastRequest->requested_at).' · '.($lastRequest->document?->name ?? '—').($lastRequest->note ? ' — '.$lastRequest->note : ''))])
                        @include('applications.file._kv', ['k' => __('m04.file.completion_reply'), 'v' => e($lastRequest->fulfilled_at ? __('m04.file.completion_replied', ['date' => $fmt($lastRequest->fulfilled_at)]) : __('m04.file.completion_waiting'))])
                    </dl>
                @else
                    <p class="py-2 text-sm text-muted">{{ __('m04.file.completion_none') }}</p>
                @endif
                <p class="mt-3 text-xs text-muted leading-relaxed">{{ __('m04.file.completion_note') }}</p>
            </div>
        </section>
    </div>
</div>
