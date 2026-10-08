{{-- M10 S01 الاشتراك الحالي (ص 57). --}}
@php
    $plan = $subscription?->plan;
    $live = $subscription && in_array($subscription->status, ['trialing', 'active', 'past_due'], true);
    $statusColor = ['trialing' => 'blue', 'active' => 'green', 'past_due' => 'amber', 'canceled' => 'gray', 'expired' => 'gray'][$subscription?->status ?? 'expired'] ?? 'gray';
    $price = $plan ? ($subscription->period === 'annual' ? $plan->price_annual : $plan->price_monthly) : null;
    $limitedBranches = $plan?->max_branches !== null;
@endphp
<div class="flex flex-col xl:flex-row gap-5 items-start pt-5">
    <div class="flex-1 min-w-0 w-full">
        <section class="sf-card overflow-hidden" aria-labelledby="m10-sub-h">
            <div class="px-5 pt-5 pb-4">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 id="m10-sub-h" class="font-display text-[22px] font-semibold">{{ $plan?->display_name ?? __('m09m10.subscription.plan_name_pending') }}</h2>
                    @if ($subscription)
                        <span class="sf-badge badge-{{ $statusColor }}">{{ __('m09m10.subscription.statuses.'.$subscription->status) }}</span>
                    @endif
                </div>
                <p class="text-xs text-muted mt-1">
                    @if ($subscription?->started_at && $subscription?->renews_at)
                        {{ __('m09m10.subscription.service_period', ['from' => $subscription->started_at->translatedFormat('j F'), 'to' => $subscription->renews_at->translatedFormat('j F Y')]) }}
                    @else
                        {{ __('m09m10.subscription.service_period_unknown') }}
                    @endif
                </p>
            </div>
            <x-m09m10.strip>{{ __('m09m10.billing.separation_strip') }}</x-m09m10.strip>

            @if (! $subscription)
                <x-state-empty icon="card" :title="__('m09m10.subscription.empty_title')" :hint="__('m09m10.subscription.empty_hint')">
                    <x-slot name="actions"><a href="{{ route('subscription.index', ['tab' => 'plans']) }}" class="sf-btn sf-btn-primary">{{ __('m09m10.subscription.request_change') }}</a></x-slot>
                </x-state-empty>
            @else
                <div class="grid gap-3 sm:grid-cols-3 px-5 pt-5">
                    <div class="rounded-[14px] bg-[#FAF8F4] px-4 py-4">
                        <div class="text-xs text-muted">{{ __('m09m10.subscription.metric_status') }}</div>
                        <div class="font-display text-[26px] font-semibold mt-1">{{ __('m09m10.subscription.statuses.'.$subscription->status) }}</div>
                    </div>
                    <div class="rounded-[14px] bg-[#FAF8F4] px-4 py-4">
                        <div class="text-xs text-muted">{{ __('m09m10.subscription.metric_renewal') }}</div>
                        <div class="font-display text-[26px] font-semibold mt-1">{{ $subscription->auto_renew && $live ? __('m09m10.subscription.renew_auto') : __('m09m10.subscription.renew_manual') }}</div>
                        <div class="text-xs text-muted">{{ $subscription->renews_at?->translatedFormat('j F Y') }}</div>
                    </div>
                    <div class="rounded-[14px] bg-[#FAF8F4] px-4 py-4">
                        <div class="text-xs text-muted">{{ __('m09m10.subscription.metric_value') }}</div>
                        @if ($price !== null)
                            <div class="font-display text-[26px] font-semibold mt-1 whitespace-nowrap">{{ \App\Support\M09M10\Display::money($price, $plan->currency) }}</div>
                            <div class="text-xs text-muted">{{ __('m09m10.billing.per_period.'.$subscription->period) }}</div>
                        @else
                            <div class="font-display text-[22px] font-semibold mt-1 text-muted">{{ __('m09m10.subscription.value_pending') }}</div>
                        @endif
                    </div>
                </div>
                <div class="px-5 pt-3 pb-5">
                    @if (! empty($plan?->features))
                        <x-m09m10.kv :k="__('m09m10.subscription.features')">{{ implode(' · ', $plan->features) }}</x-m09m10.kv>
                    @else
                        <x-m09m10.kv :k="__('m09m10.subscription.features')" :muted="true">{{ __('m09m10.subscription.features_pending') }}</x-m09m10.kv>
                    @endif
                    <x-m09m10.kv :k="__('m09m10.subscription.users_allowed')">{{ $plan?->max_users !== null ? Number::format($plan->max_users) : __('m09m10.common.unlimited') }}</x-m09m10.kv>
                    <x-m09m10.kv :k="__('m09m10.subscription.branches_included')">
                        {{ $branches->pluck('name')->implode(' · ') ?: '—' }}@if ($limitedBranches) <span class="text-muted font-normal">({{ $branches->count() }}/{{ $plan->max_branches }})</span>@endif
                    </x-m09m10.kv>
                    <x-m09m10.kv :k="__('m09m10.subscription.payment_method')">
                        <a href="{{ route('subscription.index', ['tab' => 'payments']) }}" class="text-primary-700 hover:underline">{{ $defaultMethod ? ($defaultMethod->label ?: __('messages.subscription.providers.'.$defaultMethod->provider)).' '.$defaultMethod->masked : __('m09m10.subscription.no_method') }}</a>
                    </x-m09m10.kv>
                </div>
            @endif
        </section>
    </div>

    <aside class="w-full xl:w-[340px] shrink-0 flex flex-col gap-4" aria-label="{{ __('m09m10.common.rules') }}">
        <x-m09m10.side-card :title="__('m09m10.subscription.side.assume_title')">
            <x-m09m10.note>{{ __('m09m10.subscription.side.assume_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.subscription.side.expiry_title')">
            <x-m09m10.kv :k="__('m09m10.subscription.side.expiry_data')">{{ __('m09m10.subscription.side.expiry_data_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.subscription.side.expiry_restricted')">{{ __('m09m10.subscription.side.expiry_restricted_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.subscription.side.expiry_read')" :muted="true">{{ __('m09m10.subscription.side.expiry_read_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.subscription.side.expiry_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.subscription.side.campaigns_title')">
            <x-m09m10.kv :k="__('m09m10.subscription.side.campaigns_owner')"><a href="{{ route('campaigns.index') }}" class="text-primary-700 hover:underline">{{ __('m09m10.subscription.side.campaigns_owner_v') }}</a></x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.subscription.side.campaigns_invoices')">{{ __('m09m10.subscription.side.campaigns_invoices_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.subscription.side.campaigns_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
    </aside>
</div>

@if ($canFinance && $subscription && $live)
    <x-m09m10.dialog name="m10-renewal" maxWidth="md">
        <form method="POST" action="{{ route('subscription.renewal') }}" class="p-6 space-y-4">
            @csrf
            <h2 class="text-lg font-bold font-display text-ink">{{ __('m09m10.subscription.renewal_title') }}</h2>
            <p class="text-xs text-muted">{{ __('m09m10.subscription.renewal_hint') }}</p>
            <input type="hidden" name="auto_renew" value="{{ $subscription->auto_renew ? 0 : 1 }}">
            <div class="flex justify-end gap-2">
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ $subscription->auto_renew ? __('m09m10.subscription.renewal_off') : __('m09m10.subscription.renewal_on') }}</button>
            </div>
        </form>
    </x-m09m10.dialog>
@endif
