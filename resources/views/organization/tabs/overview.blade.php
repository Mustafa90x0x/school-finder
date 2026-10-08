{{-- M06 S01 نظرة عامة (لوحة التصميم ص 28): اكتمال الملف الموزون + تغييرات غير منشورة | حالة النشر · عناصر تحتاج مراجعة · أرقام من موديولات أخرى --}}
@php
    $pending = $completeness->where('done', false)->sortByDesc('required')->values();
    $isEmptyProfile = blank($org->description) && $branches->isEmpty();
    $moduleLink = function (string $module, string $url, string $label) use ($canModule) {
        return $canModule[$module]
            ? '<a href="'.e($url).'" class="font-medium text-primary-700 hover:underline">'.e($label).'</a>'
            : '<span class="text-muted" title="'.e(__('m06.no_module', ['module' => __('messages.module.' . $module)])).'">'.e($label).'</span>';
    };
@endphp

@if ($isEmptyProfile)
    <section class="m06-card">
        <div class="m06-emp">
            <x-icon name="building" class="w-6 h-6 text-muted" />
            <h3>{{ __('m06.states.empty_profile_title') }}</h3>
            <p>{{ __('m06.states.empty_profile_body') }}</p>
            <a href="{{ $tabUrl('basic') }}" class="sf-btn sf-btn-primary mt-1.5">{{ __('messages.org.tabs.basic') }}</a>
        </div>
    </section>
@else
<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        {{-- اكتمال الملف --}}
        <section class="m06-card overflow-hidden" aria-labelledby="m06-complete">
            <div class="flex items-center justify-between gap-4 px-5 py-[18px]">
                <div>
                    <h2 id="m06-complete" class="m06-title !text-base">{{ __('m06.overview.completeness') }}</h2>
                    <p class="mt-1 text-xs text-muted">{{ __('m06.overview.completeness_hint') }}</p>
                </div>
                <span class="font-display text-[28px] font-semibold" aria-hidden="true">{{ Number::format($score) }}٪</span>
            </div>
            <div class="px-5 pb-4">
                <div class="h-2.5 rounded-full bg-gray-100 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $score }}" aria-label="{{ __('m06.overview.completeness') }} {{ $score }}٪">
                    <div class="h-full bg-primary" style="width: {{ $score }}%"></div>
                </div>
            </div>
            <div class="px-5 pb-[18px]">
                @forelse ($pending as $item)
                    <div class="m06-row">
                        <span>
                            <span class="block font-medium text-ink">{{ $item['label'] }}</span>
                            <span class="text-xs text-muted" id="m06-pend-{{ $loop->index }}">{{ $item['sub'] }}@unless ($item['available']) · {{ __('m06.overview.unavailable_reason') }}@endunless</span>
                        </span>
                        <span class="flex items-center gap-2">
                            <span class="m06-bd {{ $item['required'] ? 'b-amber' : 'b-gray' }}">{{ $item['required'] ? __('m06.overview.required') : __('m06.overview.optional') }}</span>
                            @if ($item['available'])
                                <a href="{{ $tabUrl($item['tab']) }}" class="sf-btn sf-btn-secondary m06-btn-xs" aria-label="{{ __('m06.overview.fix') }}: {{ $item['label'] }}">{{ __('m06.overview.fix') }}</a>
                            @else
                                <button type="button" class="sf-btn sf-btn-secondary m06-btn-xs" disabled title="{{ __('m06.overview.unavailable_reason') }}" aria-label="{{ __('m06.overview.fix') }}: {{ $item['label'] }}" aria-describedby="m06-pend-{{ $loop->index }}">{{ __('m06.overview.fix') }}</button>
                            @endif
                        </span>
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('m06.overview.all_done') }}</p>
                @endforelse
            </div>
        </section>

        {{-- تغييرات غير منشورة --}}
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-unpub">
            <div class="flex items-center justify-between gap-3">
                <h2 id="m06-unpub" class="m06-title">{{ __('m06.overview.unpublished') }}</h2>
                <a href="{{ $tabUrl('publish') }}" class="text-xs font-medium text-primary-700 hover:underline">{{ __('m06.overview.review_all') }}</a>
            </div>
            @forelse ($changes->take(3) as $change)
                <div class="m06-row">
                    <span>
                        <a href="{{ $tabUrl($change['area']) }}" class="block font-semibold text-primary-700 hover:underline py-0.5">{{ $change['label'] }}</a>
                        <span class="text-xs text-muted">{{ \App\Services\OrgDraftService::when($change['at']) }} · {{ $change['by'] ?? $ui('unknown_author') }}</span>
                    </span>
                    <span class="m06-bd b-amber">{{ __('m06.overview.badge_unpublished') }}</span>
                </div>
            @empty
                <p class="mt-3 text-sm text-muted">{{ __('m06.overview.no_changes') }}</p>
            @endforelse
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        {{-- حالة النشر --}}
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-pubstate">
            <h2 id="m06-pubstate" class="m06-title">{{ __('m06.overview.pub_status') }}</h2>
            <div class="m06-row">
                <span class="k">{{ __('m06.overview.published_version') }}</span>
                <span class="v">{{ $lastPublished ? __('m06.overview.published_value', ['rev' => $lastPublished->rev, 'date' => $lastPublished->created_at?->translatedFormat('j F Y')]) : __('m06.overview.never_published') }}</span>
            </div>
            <div class="m06-row">
                <span class="k">{{ __('m06.overview.current_version') }}</span>
                <span class="v">{{ $changesCount ? __('m06.overview.current_draft', ['changes' => trans_choice('m06.header.changes', $changesCount, ['count' => $changesCount])]) : __('m06.overview.current_synced') }}</span>
            </div>
            <div class="m06-row">
                <span class="k">{{ __('m06.overview.publish_owner') }}</span>
                <span class="v">{{ __('m06.overview.publish_owner_value') }}</span>
            </div>
            <a href="{{ $tabUrl('publish') }}" class="sf-btn sf-btn-primary w-full mt-3">{{ __('m06.overview.open_publish') }}</a>
        </section>

        {{-- عناصر تحتاج مراجعة --}}
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-needs">
            <h2 id="m06-needs" class="m06-title">{{ __('m06.overview.needs_review') }}</h2>
            @forelse ($needsReview as $credential)
                <div class="flex items-start gap-2.5 mt-2.5 px-3.5 py-3 rounded-lg bg-amber-100 text-amber-700" role="note">
                    <x-icon name="alert" class="w-4 h-4 shrink-0 mt-0.5" />
                    <a href="{{ $tabUrl('basic') }}" class="text-xs grow !text-amber-700 hover:underline">
                        {{ __($credential->expires_at->isPast() ? 'm06.overview.credential_expired' : 'm06.overview.credential_expiring', ['title' => $credential->title, 'date' => $credential->expires_at->translatedFormat('j F Y')]) }}
                    </a>
                </div>
            @empty
                <p class="mt-2.5 text-sm text-muted">{{ __('m06.overview.nothing_to_review') }}</p>
            @endforelse
            <p class="m06-note">{{ __('m06.overview.credentials_note') }}</p>
        </section>

        {{-- أرقام تُقرأ من موديولات أخرى --}}
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-others">
            <h2 id="m06-others" class="m06-title">{{ __('m06.overview.other_modules') }}</h2>
            <div class="m06-row"><span class="k">{{ __('m06.overview.seats_fees') }}</span><span class="v">{!! $moduleLink('M05', route('seats.index'), __('m06.overview.seats_fees_value')) !!}</span></div>
            <div class="m06-row"><span class="k">{{ __('m06.overview.visit_slots') }}</span><span class="v">{!! $moduleLink('M03', route('visits.index', ['tab' => 'availability']), __('m06.overview.from_m03')) !!}</span></div>
            <div class="m06-row"><span class="k">{{ __('m06.overview.branch_register') }}</span><span class="v">{!! $moduleLink('M11', route('settings.index', ['tab' => 'structure']), __('m06.overview.from_m11')) !!}</span></div>
            <p class="m06-note">{{ __('m06.overview.other_modules_note') }}</p>
        </section>
    </aside>
</div>
@endif
