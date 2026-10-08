{{--
    M10 الاشتراك والفوترة — لوحة التصميم ص 57–61. الخطط والأسعار والحدود من تعريف الخطة في قاعدة البيانات فقط؛
    المعالجة الفعلية للدفع خارجية — ما يحتاج موفراً موصولاً يظهر معطّلاً بسببه، ولا نجاح يُصطنع.
--}}
@php $moduleName = __('messages.module.M10'); @endphp

<x-app-layout
    :active="'M10'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$moduleName">
            <x-slot name="actions">
                @if ($tab === 'subscribe')
                    @if (! $canFinance)
                        <x-action-button variant="secondary" :disabled="true" :reason="\App\Support\M09M10\Access::reason('finance')" reason-display="hidden">{{ __('m09m10.subscription.manage_renewal') }}</x-action-button>
                    @elseif ($subscription && in_array($subscription->status, ['trialing', 'active', 'past_due'], true))
                        <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('open-modal', 'm10-renewal')">{{ __('m09m10.subscription.manage_renewal') }}</button>
                    @else
                        <x-action-button variant="secondary" :disabled="true" :reason="__('messages.subscription.no_active_subscription')" reason-display="hidden">{{ __('m09m10.subscription.manage_renewal') }}</x-action-button>
                    @endif
                    <a href="{{ route('subscription.index', ['tab' => 'plans']) }}" class="sf-btn sf-btn-primary">{{ __('m09m10.subscription.request_change') }}</a>
                @elseif ($tab === 'invoices')
                    @if ($canExport)
                        <a href="{{ route('subscription.invoices.export') }}" class="sf-btn sf-btn-secondary">{{ __('m09m10.common.export_allowed') }}</a>
                    @else
                        <x-action-button variant="secondary" :disabled="true" :reason="\App\Support\M09M10\Access::reason('billing_export')" reason-display="hidden">{{ __('m09m10.common.export_allowed') }}</x-action-button>
                    @endif
                @endif
            </x-slot>
            <x-slot name="tabs">
                <x-tabs
                    :items="[
                        ['key' => 'subscribe', 'label' => __('messages.subscription.tabs.subscribe'), 'url' => route('subscription.index', ['tab' => 'subscribe'])],
                        ['key' => 'limits', 'label' => __('messages.subscription.tabs.limits'), 'url' => route('subscription.index', ['tab' => 'limits'])],
                        ['key' => 'plans', 'label' => __('messages.subscription.tabs.plans'), 'url' => route('subscription.index', ['tab' => 'plans'])],
                        ['key' => 'invoices', 'label' => __('messages.subscription.tabs.invoices'), 'url' => route('subscription.index', ['tab' => 'invoices'])],
                        ['key' => 'payments', 'label' => __('messages.subscription.tabs.payments'), 'url' => route('subscription.index', ['tab' => 'payments'])],
                    ]"
                    :active="$tab"
                    :label="__('m09m10.common.module_screens')"
                />
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8">
        @foreach (['subscription_form', 'plan_form', 'payment_form', 'invoice_form', 'method_form'] as $bag)
            @if ($errors->has($bag))
                <div class="mt-4 rounded-xl border border-red-100 bg-red-100 px-4 py-2.5 text-sm text-red-700" role="alert">{{ $errors->first($bag) }}</div>
            @endif
        @endforeach
        @if ($pendingChange)
            <div class="mt-4 rounded-xl border border-amber-100 bg-amber-100/70 px-4 py-2.5 text-[13px] text-amber-700" role="status">
                {{ __('m09m10.subscription.pending_change', ['plan' => $pendingChange->toPlan?->display_name, 'by' => $pendingChange->requester?->name ?? '—']) }}
                <a href="{{ route('subscription.index', ['tab' => 'plans']) }}#requests" class="font-semibold underline underline-offset-2">{{ __('m09m10.plans.requests_title') }}</a>
            </div>
        @endif
        @include('subscription.tabs.' . $tab)
    </div>
</x-app-layout>
