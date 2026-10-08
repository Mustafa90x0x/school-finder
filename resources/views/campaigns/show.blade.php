@php
/*
 * ملف الحملة — M07 S03 (تصميما الصفحتين 43 «الملخص والأداء» و44 «الباقة والمحتوى والاستهداف»).
 * الأرقام من سجلات العملاء والقبول المنسوبة يدوياً؛ ما يُقاس في مواضع المنصة لا يُقدَّر هنا.
 */
$moduleName = __('messages.module.M07');
$c = $campaign;
$tabs = [
    ['key' => 'performance', 'label' => __('m07.show.tabs.performance'), 'url' => route('campaigns.show', ['campaign' => $c, 'tab' => 'performance'])],
    ['key' => 'settings', 'label' => __('m07.show.tabs.settings'), 'url' => route('campaigns.show', ['campaign' => $c, 'tab' => 'settings'])],
];
$pkgName = $c->package ? __('messages.campaigns.packages.' . $c->package . '.name') : null;
$pkgCfg = $c->package ? ($packages[$c->package] ?? null) : null;
$priceText = function ($c) use ($pkgCfg) {
    if (! $pkgCfg) { return '—'; }
    return $pkgCfg['price'] === null
        ? __('messages.campaigns.package.price_placeholder') . ' / أسبوع'
        : __('messages.campaigns.package.per_week', ['price' => number_format($pkgCfg['price'])]);
};
$period = function () use ($c) {
    if (! $c->start_at || ! $c->end_at) { return null; }
    return $c->start_at->format('Y-m') === $c->end_at->format('Y-m')
        ? $c->start_at->format('j') . ' – ' . $c->end_at->translatedFormat('j F Y')
        : $c->start_at->translatedFormat('j F') . ' – ' . $c->end_at->translatedFormat('j F Y');
};
$daysText = function (?int $n) {
    return match (true) {
        $n === null => '—',
        $n === 1 => __('messages.campaigns.package.day_1'),
        $n === 2 => __('messages.campaigns.package.day_2'),
        default => __('messages.campaigns.package.days', ['count' => $n]),
    };
};
$stagesText = collect($c->stages ?? [])->map(fn ($k) => __('messages.campaigns.stages.' . $k))->implode('، ');
$geoText = $c->governorate
    ? $c->governorate . ($c->area ? ' · ' . $c->area : '') . (count($c->neighborhoods ?? []) ? ' · ' . (count($c->neighborhoods) === 1 ? $c->neighborhoods[0] : __('messages.campaigns.targeting.neighborhoods_count', ['count' => count($c->neighborhoods)])) : '')
    : '—';
$meta = collect([
    $c->outcome ? __('m07.show.meta_outcome', ['outcome' => __('messages.campaigns.outcomes.' . $c->outcome)]) : null,
    $c->branch?->name,
    $stagesText ?: null,
    $c->academicYear?->name,
    $period(),
    __('m07.show.meta_version', ['n' => $c->version]),
])->filter()->implode(' · ');
$why = $canManage ? null : __('m07.show.no_record');
$live = in_array($c->status, ['active', 'paused'], true);
$money = fn ($v) => number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2) . ' ج.م';
@endphp

<x-app-layout
    :active="'M07'"
    title="{{ $c->name }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('campaigns.index')],
        ['label' => __('m07.show.crumb'), 'url' => route('campaigns.show', $c)],
        ['label' => $tab === 'settings' ? __('m07.show.crumb_settings') : __('m07.show.tabs.' . $tab)],
    ]"
>
    <x-slot name="header">
        {{-- رأس ملف الحملة على شريط أبيض بحد سفلي (تصميم 43/44): الرجوع · العنوان والشارات · الإجراءات · التبويبات --}}
        <div class="bg-surface border-b border-line">
        <div class="px-4 lg:px-8 pt-6">
            <a href="{{ route('campaigns.index') }}" class="text-sm font-semibold text-primary-700 hover:underline">→ {{ __('m07.show.back') }}</a>
        </div>
        <x-page-header :title="$c->name" :subtitle="$meta" class="!pt-2 !pb-0">
            <x-slot name="badge">
                <span class="sf-badge badge-{{ $state['color'] }}">{{ $state['label'] }}</span>
                @if ($pkgName)<span class="sf-badge badge-gray" dir="ltr">{{ $pkgName }}</span>@endif
            </x-slot>
            <x-slot name="actions">
                <div class="flex flex-col gap-1.5">
                <div class="flex flex-wrap items-center gap-2">
                @if ($c->status === 'active')
                    <form method="POST" action="{{ route('campaigns.status', ['campaign' => $c, 'action' => 'pause']) }}">@csrf
                        <button class="sf-btn sf-btn-secondary" @disabled($why) @if ($why) title="{{ $why }}" @endif>{{ __('m07.show.pause') }}</button>
                    </form>
                @elseif ($c->status === 'paused')
                    <form method="POST" action="{{ route('campaigns.status', ['campaign' => $c, 'action' => 'resume']) }}">@csrf
                        <button class="sf-btn sf-btn-secondary" @disabled($why || $state['key'] === 'blocked') @if ($why || $state['reason']) title="{{ $why ?? $state['reason'] }}" @endif>{{ __('m07.show.resume') }}</button>
                    </form>
                @elseif ($c->status === 'draft')
                    @if ($why)
                        <button type="button" class="sf-btn sf-btn-primary" disabled title="{{ $why }}">{{ __('m07.show.continue') }}</button>
                    @else
                        <a class="sf-btn sf-btn-primary" href="{{ route('campaigns.create', ['step' => $resumeStep, 'campaign' => $c->id]) }}">{{ __('m07.show.continue') }}</a>
                    @endif
                @else
                    <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('m07.show.resume_denied_ended') }}">{{ __('m07.show.resume') }}</button>
                @endif

                @if ($c->status !== 'draft' || $c->paid_at)
                    <button type="button" class="sf-btn sf-btn-secondary"
                            @if ($upgradeBlocker) disabled title="{{ $upgradeBlocker }}" aria-describedby="m07-upgrade-why" @else x-data @click="$dispatch('open-modal', 'campaign-upgrade')" @endif>
                        {{ __('m07.show.upgrade') }}
                    </button>
                @endif

                @if ($c->status === 'draft')
                    <form method="POST" action="{{ route('campaigns.destroy', $c) }}" onsubmit="return confirm(@js(__('m07.show.delete_draft') . '؟'))">@csrf @method('DELETE')
                        <button class="sf-btn sf-btn-secondary" @disabled($why) @if ($why) title="{{ $why }}" @endif>{{ __('m07.show.delete_draft') }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('campaigns.duplicate', $c) }}">@csrf
                        <button class="sf-btn sf-btn-secondary" @disabled($why) @if ($why) title="{{ $why }}" @endif>{{ __('m07.show.copy') }}</button>
                    </form>
                @endif
                </div>
                @if (($c->status !== 'draft' || $c->paid_at) && $upgradeBlocker)
                    {{-- سبب تعطيل «ترقية الباقة» ظاهر لا في التلميح وحده؛ w-0 min-w-full حتى لا يوسّع عمود الإجراءات --}}
                    <p id="m07-upgrade-why" class="w-0 min-w-full text-xs text-muted text-end">{{ __('m07.show.upgrade_disabled', ['reason' => $upgradeBlocker]) }}</p>
                @endif
                </div>
            </x-slot>
            <x-slot name="tabs">
                <x-tabs :items="$tabs" :active="$tab" :crumb="false" :label="__('messages.campaigns.record_tabs_label')" class="border-b-0" />
            </x-slot>
        </x-page-header>
        </div>
    </x-slot>

    <div class="px-4 lg:px-8 pt-5 pb-10">
        @foreach (['status_form', 'package', 'payment_method_id', 'attribution_form'] as $err)
            @if ($errors->has($err))
                <div class="mb-4 rounded-xl border border-red-500/30 bg-red-100 px-4 py-3 text-sm text-red-700" role="alert">{{ $errors->first($err) }}</div>
            @endif
        @endforeach
        @if ($pendingInvoice)
            <div class="mb-4 rounded-xl border border-amber-500/30 bg-amber-100 px-4 py-3 text-sm text-amber-800" role="status">
                {{ __('m07.show.pending_upgrade', ['package' => __('messages.campaigns.packages.' . $c->pending_package . '.name'), 'invoice' => $pendingInvoice->number]) }}
                <a class="font-semibold underline" href="{{ route('subscription.index', ['tab' => 'invoices']) }}">{{ __('messages.campaigns.review.a_invoices_value') }}</a>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22.5rem] gap-4 items-start">
            <div class="space-y-4 min-w-0">
                @if ($tab === 'performance')
                    @include('campaigns.show._performance')
                @else
                    @include('campaigns.show._setup')
                @endif
            </div>
            <aside class="space-y-4">
                @if ($tab === 'performance')
                    @include('campaigns.show._performance_aside')
                @else
                    @include('campaigns.show._setup_aside')
                @endif
            </aside>
        </div>
    </div>

    {{-- ترقية الباقة — إجراء مستقل يُسجَّل منفذه وتوقيته (فاتورة غير مدفوعة إن لم تتصل بوابة الدفع). --}}
    @unless ($upgradeBlocker)
        <x-modal name="campaign-upgrade" maxWidth="lg">
            <form method="POST" action="{{ route('campaigns.upgrade', $c) }}" class="p-6" x-data="{ to: @js(array_key_first(array_filter($upgradeTargets, fn ($a) => $a !== null))) }">
                @csrf
                <h2 class="text-lg font-bold font-display">{{ __('m07.upgrade.title') }}</h2>
                <fieldset class="mt-4">
                    <legend class="sf-field-label">{{ __('m07.upgrade.to') }}</legend>
                    <div class="space-y-2">
                        @foreach ($upgradeTargets as $key => $amount)
                            <label class="flex items-center justify-between gap-3 rounded-xl border border-line px-4 py-3 {{ $amount === null ? 'opacity-60' : 'cursor-pointer' }}">
                                <span class="flex items-center gap-2">
                                    <input type="radio" name="package" value="{{ $key }}" x-model="to" @disabled($amount === null)>
                                    <span class="font-semibold" dir="ltr">{{ __('messages.campaigns.packages.' . $key . '.name') }}</span>
                                </span>
                                <span class="text-sm">{{ $amount === null ? __('messages.campaigns.package.price_placeholder') : __('m07.upgrade.amount') . ': ' . $money($amount) }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="mt-4">
                    <label for="m07-up-method" class="sf-field-label">{{ __('m07.upgrade.method') }}</label>
                    @if ($paymentMethods->isEmpty())
                        <p class="text-sm text-amber-700">{{ __('m07.upgrade.no_methods') }}</p>
                    @else
                        <select id="m07-up-method" name="payment_method_id" class="sf-input">
                            @foreach ($paymentMethods as $m)
                                <option value="{{ $m->id }}">{{ trim(($m->label ?: __('messages.campaigns.package.method')) . ($m->masked ? ' · ' . $m->masked : '')) }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                @unless ($gatewayConnected)
                    <p class="mt-3 rounded-xl bg-amber-100 px-4 py-3 text-sm text-amber-800">{{ __('m07.payment.not_connected') }} {{ __('m07.upgrade.invoice_issued', ['invoice' => '…']) }}</p>
                @endunless
                <p class="mt-3 text-sm text-muted">{{ __('m07.upgrade.note') }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary" x-on:click="$dispatch('close')">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary" @disabled($paymentMethods->isEmpty())>{{ $gatewayConnected ? __('m07.upgrade.submit') : __('m07.upgrade.submit_invoice') }}</button>
                </div>
            </form>
        </x-modal>
    @endunless
</x-app-layout>
