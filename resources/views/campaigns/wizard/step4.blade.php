{{-- الخطوة 4 — المراجعة والنشر (تصميم M07 S05): كل سطر رابط إلى خطوته. --}}
@php
    $pkgName = $c?->package ? __('messages.campaigns.packages.' . $c->package . '.name') : '—';
    $pkgPlacements = $c?->package ? ($packages[$c->package]['placements'] ?? []) : [];
    $amount = $c?->package ? \App\Services\CampaignService::amountFor($c->package, $c->start_at, $c->end_at) : null;
    $amountText = $amount !== null ? number_format($amount) . ' ج.م' : __('messages.campaigns.package.price_placeholder');
    $payment = match (true) {
        $c?->paid_at !== null => __('m07.review.payment_paid', ['amount' => number_format((float) $c->paid_amount) . ' ج.م']),
        ($invoice ?? null) && $invoice->status === 'pending' => __('m07.review.payment_invoice', ['amount' => $amountText, 'invoice' => $invoice->number]),
        $c?->payment_requested_at !== null => __('m07.review.payment_requested', ['amount' => $amountText]),
        default => __('messages.campaigns.review.unpaid'),
    };
    $pkgPrice = $c?->package ? (($packages[$c->package]['price'] ?? null) === null
        ? __('messages.campaigns.package.price_placeholder') . ' / أسبوع'
        : __('messages.campaigns.package.per_week', ['price' => number_format($packages[$c->package]['price'])])) : null;
    $fmt = fn ($d) => $d?->translatedFormat('j F Y');
    $geoText = $c?->governorate
        ? trim($c->governorate . ($c->area ? ' · ' . $c->area : '') . (count($c->neighborhoods ?? []) ? ' · ' . (count($c->neighborhoods) === 1 ? $c->neighborhoods[0] : __('messages.campaigns.targeting.neighborhoods_count', ['count' => count($c->neighborhoods)])) : ''))
        : '—';
    $days = ($c?->start_at && $c?->end_at) ? (int) $c->start_at->copy()->startOfDay()->diffInDays($c->end_at->copy()->startOfDay()) + 1 : null;
    $daysText = match (true) {
        $days === null => '',
        $days === 1 => __('messages.campaigns.package.day_1'),
        $days === 2 => __('messages.campaigns.package.day_2'),
        default => __('messages.campaigns.package.days', ['count' => $days]),
    };
    $pathName = __('messages.campaigns.creative.paths')[$c?->outcome] ?? '';
    $rows = [
        ['r_package', $c?->package ? $pkgName . ' · ' . $pkgPrice : '—', 3],
        ['r_payment', $payment, 3],
        ['r_name', $c?->name ?: '—', 1],
        ['r_outcome', $c?->outcome ? __('messages.campaigns.outcomes.' . $c->outcome) : '—', 1],
        ['r_placement', $pkgPlacements ? \App\Services\Ads\CampaignOpsService::placementsSummary($pkgPlacements) : '—', 3],
        ['r_period', $c?->start_at ? $fmt($c->start_at) . ' → ' . ($fmt($c->end_at) ?? '…') . ($daysText ? ' · ' . $daysText : '') : '—', 3],
        ['r_areas', $geoText, 1],
        ['r_stage', collect($c?->stages ?? [])->map(fn ($k) => __('messages.campaigns.stages.' . $k))->implode('، ') ?: '—', 1],
        ['r_curriculum', collect($c?->curricula ?? [])->map(fn ($k) => __('messages.campaigns.curricula.' . $k))->implode('، ') ?: __('messages.campaigns.targeting.all_curricula'), 1],
        ['r_branch_year', trim(($c?->branch?->name ?? '') . ' · ' . ($c?->academicYear?->name ?? ''), ' ·') ?: '—', 1],
        ['r_headline', $c?->headline ?: '—', 2],
        ['r_cta', $c?->cta ? __('messages.campaigns.ctas.' . $c->cta) . ' · ' . ($pathEnabled ? __('messages.campaigns.review.path_ok') : __('messages.campaigns.review.path_off')) : '—', 2],
    ];
    $allMet = $launchChecks !== [] && ! in_array(false, $launchChecks, true);
@endphp

@if ($stepMissing !== [])
    <div class="rounded-xl border border-amber-500/30 bg-amber-100 px-4 py-3 text-sm text-amber-700" role="status">
        {{ __('messages.campaigns.review.incomplete') }}: {{ implode('، ', $stepMissing) }}
    </div>
@endif

<section class="sf-card p-5 lg:px-6" aria-labelledby="cw-review-title">
    <h2 id="cw-review-title" class="text-base font-semibold font-display">{{ __('messages.campaigns.review.title') }}</h2>
    <p class="mt-1 text-sm text-muted">{{ __('messages.campaigns.review.subtitle') }}</p>

    <ul class="mt-4 divide-y divide-line">
        @foreach ($rows as [$key, $value, $toStep])
            <li>
                <a href="{{ route('campaigns.create', ['step' => $toStep, 'campaign' => $c?->id]) }}"
                   class="group grid grid-cols-[10rem_minmax(0,1fr)_auto] items-center gap-4 rounded-lg px-2 py-3.5 text-sm hover:bg-primary-50/60">
                    <span class="text-muted">{{ __('messages.campaigns.review.' . $key) }}</span>
                    <span class="font-semibold text-ink">{{ $value }}</span>
                    <x-icon name="chevron-left" class="w-4 h-4 text-muted group-hover:text-primary-700" />
                    <span class="sr-only">— {{ __('messages.common.edit') }} ({{ __('messages.campaigns.steps.' . $toStep) }})</span>
                </a>
            </li>
        @endforeach
    </ul>

    @if ($allMet)
        <p class="mt-4 flex items-start gap-2 rounded-xl bg-green-100 px-4 py-3 text-sm text-green-800">
            <x-icon name="check" class="w-4 h-4 shrink-0 mt-0.5" />
            {{ __('messages.campaigns.review.confirm_note', ['date' => $c?->start_at?->translatedFormat('j F') ?? '—']) }}
        </p>
    @else
        <p class="mt-4 flex items-start gap-2 rounded-xl bg-amber-100 px-4 py-3 text-sm text-amber-800">
            <x-icon name="alert" class="w-4 h-4 shrink-0 mt-0.5" />
            {{ __('messages.campaigns.review.blocked_note') }}
        </p>
    @endif
</section>
