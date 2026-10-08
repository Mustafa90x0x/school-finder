@php
/* T1 ملخص وبيانات (لوحة التصميم ص 16). */
use App\Services\M04\AdmissionState;

$e = fn ($v) => e($v ?: '—');
$sentAt = collect($timeline)->first()['done'] ? $timeline[0]['value'] : null;
$gaps = AdmissionState::gaps($application);
$optionalPending = $application->documents->filter(fn ($d) => ! $d->required && $d->status === 'submitted')->count();
$next = AdmissionState::next($application);
$nextTab = match (true) {
    in_array(AdmissionState::stage($application), ['draft', 'submitted', 'initial_review', 'needs_completion'], true) => 'documents',
    AdmissionState::stage($application) === 'in_eval' => 'evaluation',
    default => 'decision',
};
$nextLabel = ['documents' => __('m04.file.open_docs'), 'evaluation' => __('m04.file.open_assess'), 'decision' => __('m04.file.open_decision')][$nextTab];
$correct = $canWrite
    ? '<button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch(\'sf-open-edit\')">'.e(__('m04.file.correct')).'</button>'
    : '<button type="button" class="sf-btn sf-btn-secondary" disabled title="'.e(__('m04.why.no_record_permission')).'">'.e(__('m04.file.correct')).'</button>';
@endphp
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_26.5rem] gap-4 items-start">
    <div class="space-y-4">
        <section class="sf-card">
            @include('applications.file._card_open', [
                'title' => __('m04.file.official_title'),
                'sub' => __('m04.file.official_sub', ['when' => $sentAt ? __('m04.file.official_sent', ['date' => $sentAt]) : __('m04.file.official_not_sent')]),
                'actionHtml' => $correct,
            ])
            <div class="px-5 py-3">
                <dl>
                    @include('applications.file._kv', ['k' => __('m04.file.f_branch'), 'v' => $e($application->branch?->name)])
                    @include('applications.file._kv', ['k' => __('m04.file.f_grade'), 'v' => $e($application->grade)])
                    @include('applications.file._kv', ['k' => __('m04.file.f_year'), 'v' => '<span class="bidi-ltr">'.$e($application->academicYear?->name).'</span>'])
                    @include('applications.file._kv', ['k' => __('m04.file.f_student'), 'v' => $e($application->full_name)])
                    @include('applications.file._kv', ['k' => __('m04.file.f_birth'), 'v' => '<span class="bidi-ltr">'.$e($application->birth_date?->format('Y-m-d')).'</span>'])
                    @include('applications.file._kv', ['k' => __('m04.file.f_english'), 'v' => '<span class="bidi-ltr">'.$e($application->english_name).'</span>'])
                    @include('applications.file._kv', ['k' => __('m04.file.f_guardian'), 'v' => $e($application->guardian_name)])
                    @include('applications.file._kv', ['k' => __('m04.file.f_relation'), 'v' => $e($application->guardian_relation)])
                    @include('applications.file._kv', ['k' => __('m04.file.f_phone'), 'v' => '<span class="bidi-ltr">'.$e(AdmissionState::maskPhone($application->phone)).'</span>'])
                    @include('applications.file._kv', ['k' => __('m04.file.f_email'), 'v' => '<span class="bidi-ltr">'.$e($application->email).'</span>'])
                    @include('applications.file._kv', ['k' => __('m04.file.f_lead'), 'v' => $application->opportunity
                        ? '<a class="text-primary-700 underline underline-offset-2 bidi-ltr" href="'.e(route('leads.show', $application->opportunity)).'">'.e($application->opportunity->reference ?? ('#'.$application->opportunity->id)).'</a>'
                        : '—'])
                </dl>
                <p class="mt-3 text-xs text-muted leading-relaxed">{{ __('m04.file.snapshot_note') }}</p>
            </div>
        </section>

        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.path_title'), 'sub' => __('m04.file.path_sub')])
            <ol class="px-5 py-3">
                @foreach ($timeline as $step)
                    <li class="flex items-center justify-between gap-3 py-2.5 border-b border-[#F0EDE6] last:border-0 text-[13px]">
                        <span class="font-semibold {{ $step['done'] ? 'text-ink' : 'text-muted' }}">{{ $step['label'] }}</span>
                        <span class="text-xs text-muted text-end">{{ $step['value'] }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>

    <div class="space-y-4">
        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.policy_title')])
            <div class="px-5 py-3">
                <dl>
                    @include('applications.file._kv', ['k' => __('m04.file.policy'), 'v' => e(__('m04.file.policy_version'))])
                    @include('applications.file._kv', ['k' => __('m04.file.policy_effective'), 'v' => e(__('m04.file.policy_effective_value'))])
                    @include('applications.file._kv', ['k' => __('m04.file.policy_scope'), 'v' => e(collect([$application->branch?->name, $application->grade, $application->academicYear?->name])->filter()->implode(' · '))])
                </dl>
                <p class="mt-3 text-xs text-muted leading-relaxed">{{ __('m04.file.policy_note') }}</p>
            </div>
        </section>

        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.gaps_title')])
            <div class="px-5 py-4 space-y-3">
                <div class="font-semibold {{ ($gaps['tone'] ?? 'muted') === 'need' ? 'text-amber-800' : 'text-ink' }}">{{ $gaps['label'] ?? '—' }}</div>
                @if ($optionalPending > 0)
                    <p class="text-xs text-muted">{{ trans_choice('m04.file.gaps_optional_pending', $optionalPending, ['count' => $optionalPending]) }}</p>
                @endif
                <div class="flex">
                    <a href="{{ route('applications.show', ['application' => $application, 'tab' => 'documents']) }}" class="sf-btn sf-btn-secondary">{{ __('m04.file.open_docs') }}</a>
                </div>
            </div>
        </section>

        <section class="sf-card">
            @include('applications.file._card_open', ['title' => __('m04.file.next_title')])
            <div class="px-5 py-4 space-y-3">
                <div class="font-semibold text-ink">{{ $next ?? __('m04.file.none_next') }}</div>
                <div class="flex">
                    <a href="{{ route('applications.show', ['application' => $application, 'tab' => $nextTab]) }}" class="sf-btn sf-btn-primary">{{ $nextLabel }}</a>
                </div>
            </div>
        </section>
    </div>
</div>
