{{-- العمود الجانبي (يسار في RTL) حسب الخطوة. القيم الحيّة من النموذج نفسه (Alpine). --}}
@if ($step === 1)
    <section class="sf-card px-5 py-[18px]" aria-labelledby="cw-summary-title">
        <h2 id="cw-summary-title" class="text-[15px] font-semibold font-display">{{ __('messages.campaigns.summary.title') }}</h2>
        <dl class="mt-1.5 divide-y divide-line text-[13px]">
            @foreach (['areas' => 'summaryAreas', 'stages' => 'summaryStages', 'curriculum' => 'summaryCurricula', 'branch_year' => 'summaryBranchYear', 'outcome' => 'summaryOutcome'] as $key => $getter)
                <div class="flex items-start justify-between gap-4 py-2.5">
                    <dt class="text-muted shrink-0">{{ __('messages.campaigns.summary.' . $key) }}</dt>
                    <dd class="font-semibold text-ink text-end" x-text="{{ $getter }}"></dd>
                </div>
            @endforeach
        </dl>
    </section>

    {{-- لا يُعرض رقم وصول مقدّر بلا مصدر بيانات قياس للمنطقة والمرحلة. --}}
    <section class="sf-card px-5 py-[18px]" aria-labelledby="cw-reach-title">
        <h2 id="cw-reach-title" class="text-[15px] font-semibold font-display">{{ __('messages.campaigns.summary.reach_title') }}</h2>
        <p class="mt-2 text-[28px] leading-tight font-bold font-display">{{ __('messages.campaigns.summary.reach_unavailable') }}</p>
        <p class="mt-2 text-xs text-muted leading-relaxed">{{ __('messages.campaigns.summary.reach_hint') }}</p>
    </section>

    <section class="sf-card px-5 py-[18px]" aria-labelledby="cw-accuracy-title">
        <h2 id="cw-accuracy-title" class="text-[15px] font-semibold font-display">{{ __('messages.campaigns.summary.accuracy_title') }}</h2>
        <p class="mt-2 text-xs text-muted leading-relaxed">{{ __('messages.campaigns.summary.accuracy_hint') }}</p>
    </section>
@elseif ($step === 2)
    <section class="sf-card px-5 py-[18px]" aria-labelledby="cw-adprev-title">
        <h2 id="cw-adprev-title" class="mb-3 text-[15px] font-semibold font-display">{{ __('messages.campaigns.adpreview.title') }}</h2>
        @include('campaigns.wizard._ad_card')
        <p class="mt-3 text-xs text-muted leading-relaxed">{{ __('messages.campaigns.adpreview.note') }}</p>
    </section>

    <section class="sf-card px-5 py-[18px]" aria-labelledby="cw-placement-title">
        <h2 id="cw-placement-title" class="text-[15px] font-semibold font-display">{{ __('messages.campaigns.adpreview.placement_title') }}</h2>
        <dl class="mt-1.5 divide-y divide-line text-[13px]">
            <div class="flex items-start justify-between gap-4 py-2.5">
                <dt class="text-muted">{{ __('messages.campaigns.adpreview.package') }}</dt>
                <dd class="text-end" x-text="pkg ? pkg.name : labels.notChosen"></dd>
            </div>
            <div class="flex items-start justify-between gap-4 py-2.5">
                <dt class="text-muted">{{ __('messages.campaigns.adpreview.placement') }}</dt>
                <dd class="font-semibold text-end" aria-live="polite" x-text="placementLabel + ' — ' + @js(__('messages.campaigns.adpreview.base'))"></dd>
            </div>
        </dl>
        <button type="button" class="sf-btn sf-btn-secondary mt-3 w-full justify-center" @click="nextPlacement()">{{ __('messages.campaigns.adpreview.switch') }}</button>
    </section>
@elseif ($step === 4)
    @php $allMet = ! in_array(false, $launchChecks, true); @endphp
    <section class="sf-card px-5 py-[18px]" aria-labelledby="cw-checks-title">
        <h2 id="cw-checks-title" class="text-[15px] font-semibold font-display">{{ __('messages.campaigns.review.checks_title') }}</h2>
        <ul class="mt-2 divide-y divide-line">
            @foreach ($launchChecks as $key => $ok)
                <li class="flex items-center justify-between gap-3 py-3">
                    <span class="font-semibold">{{ __('messages.campaigns.review.checks.' . $key) }}</span>
                    <span class="sf-badge {{ $ok ? 'badge-green' : 'badge-amber' }}">{{ $ok ? __('messages.campaigns.review.met') : __('messages.campaigns.review.unmet') }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 border-t border-line pt-3 text-xs text-muted leading-relaxed">{{ __('messages.campaigns.review.checks_note') }}</p>
    </section>

    <section class="sf-card px-5 py-[18px]" aria-labelledby="cw-after-title">
        <h2 id="cw-after-title" class="text-[15px] font-semibold font-display">{{ __('messages.campaigns.review.after_title') }}</h2>
        <dl class="mt-1.5 divide-y divide-line text-[13px]">
            <div class="flex items-start justify-between gap-4 py-2.5">
                <dt class="text-muted">{{ __('messages.campaigns.review.a_status') }}</dt>
                <dd class="font-semibold text-end">{{ __('messages.campaigns.review.a_status_value', ['date' => $campaign?->start_at?->translatedFormat('j F') ?? '—']) }}</dd>
            </div>
            <div class="flex items-start justify-between gap-4 py-2.5">
                <dt class="text-muted">{{ __('messages.campaigns.review.a_invoices') }}</dt>
                <dd class="text-end"><a href="{{ route('subscription.index', ['tab' => 'invoices']) }}" class="font-semibold text-primary-700 hover:underline">{{ __('messages.campaigns.review.a_invoices_value') }}</a></dd>
            </div>
            <div class="flex items-start justify-between gap-4 py-2.5">
                <dt class="text-muted">{{ __('messages.campaigns.review.a_leads') }}</dt>
                <dd class="text-end"><a href="{{ route('leads.index', ['source' => 'other']) }}" class="font-semibold text-primary-700 hover:underline">{{ __('messages.campaigns.review.a_leads_value') }}</a></dd>
            </div>
        </dl>
        <p class="mt-2 border-t border-line pt-3 text-xs text-muted leading-relaxed">{{ __('messages.campaigns.review.after_note') }}</p>
    </section>
@endif
