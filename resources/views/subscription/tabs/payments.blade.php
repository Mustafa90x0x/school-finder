{{--
    M10 S05 وسائل الدفع والمعاملات (ص 61). لا تُحفظ بيانات بطاقة هنا؛ «تحديث عبر موفر الدفع» وإعادة المحاولة
    تحتاجان بوابة موصولة (PaymentGateway) — معطّلتان بسببهما حتى ذلك. المعاملات من payment_transactions،
    وحالة «مؤكدة» من المصدر فقط (حدث موفر، أو سداد خارجي مسجّل بمرجعه).
--}}
@php
    $default = $methods->firstWhere('is_default', true) ?? $methods->first();
    $others = $methods->reject(fn ($m) => $m->id === $default?->id);
    $gatewayReason = __('m09m10.billing.gateway_not_connected');
    $prefInvoice = request('invoice') ? $payableInvoices->firstWhere('id', (int) request('invoice')) : null;
    $when = fn ($at) => $at === null ? '—' : ($at->isToday() ? __('m09m10.common.today_at', ['time' => $at->format('H:i')]) : $at->translatedFormat('j F H:i'));
@endphp
<div class="flex flex-col xl:flex-row gap-5 items-start pt-5">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <x-m09m10.side-card :title="__('m09m10.payments.method_title')">
            <x-slot name="action">
                @if ($gateway->isConnected() && $gateway->paymentMethodUpdateUrl(auth()->user()->organization_id) && $canFinance)
                    <a href="{{ $gateway->paymentMethodUpdateUrl(auth()->user()->organization_id) }}" class="sf-btn sf-btn-secondary sf-btn-sm" rel="noopener">{{ __('m09m10.payments.update_via_provider') }}</a>
                @else
                    <x-action-button variant="secondary" size="sm" :disabled="true" :reason="$canFinance ? $gatewayReason : \App\Support\M09M10\Access::reason('finance')" reason-display="hidden">{{ __('m09m10.payments.update_via_provider') }}</x-action-button>
                @endif
            </x-slot>
            <div class="mt-2">
                @if ($default)
                    <x-m09m10.kv :k="__('m09m10.payments.saved_method')">
                        {{ $default->label ?: __('messages.subscription.providers.'.$default->provider) }} <span class="bidi-ltr">{{ $default->masked }}</span>
                        <span class="sf-badge badge-teal ms-1">{{ __('messages.subscription.col_default') }}</span>
                    </x-m09m10.kv>
                @else
                    <x-m09m10.kv :k="__('m09m10.payments.saved_method')" :muted="true">{{ __('m09m10.payments.saved_method_pending') }}</x-m09m10.kv>
                @endif
                <x-m09m10.kv :k="__('m09m10.payments.expiry')" :muted="true">{{ __('m09m10.payments.expiry_pending') }}</x-m09m10.kv>
                @if ($default?->holder_name)
                    <x-m09m10.kv :k="__('m09m10.payments.holder')">{{ $default->holder_name }}</x-m09m10.kv>
                @else
                    <x-m09m10.kv :k="__('m09m10.payments.holder')" :muted="true">{{ __('m09m10.payments.holder_pending') }}</x-m09m10.kv>
                @endif
                @if ($others->isNotEmpty())
                    <div class="pt-3">
                        <div class="text-xs font-semibold text-muted">{{ __('m09m10.payments.other_methods') }}</div>
                        @foreach ($others as $m)
                            <div class="flex flex-wrap items-center justify-between gap-2 py-2 border-b border-[#EEEBE4] text-[13px]">
                                <span>{{ $m->label ?: __('messages.subscription.providers.'.$m->provider) }} <span class="bidi-ltr text-muted">{{ $m->masked }}</span></span>
                                @if ($canFinance)
                                    <div class="flex gap-1.5">
                                        <form method="POST" action="{{ route('subscription.methods.default', $m) }}">@csrf<button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.payments.make_default') }}</button></form>
                                        <form method="POST" action="{{ route('subscription.methods.destroy', $m) }}" onsubmit="return confirm(@js(__('m09m10.payments.remove').'؟'))">@csrf @method('DELETE')<button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm text-red-700">{{ __('m09m10.payments.remove') }}</button></form>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
            <x-m09m10.note>{{ __('m09m10.payments.method_note') }}</x-m09m10.note>
        </x-m09m10.side-card>

        <section class="sf-card overflow-hidden" aria-labelledby="m10-txn-h">
            <div class="px-5 pt-5 pb-4">
                <h2 id="m10-txn-h" class="font-display text-[15px] font-semibold">{{ __('m09m10.payments.transactions_title') }}</h2>
                <p class="text-xs text-muted mt-1">{{ __('m09m10.payments.transactions_hint') }}</p>
            </div>
            <x-m09m10.strip>{{ __('m09m10.payments.strip') }}</x-m09m10.strip>
            @if ($transactions->isEmpty())
                <x-state-empty icon="card" :title="__('m09m10.payments.empty_title')" :hint="__('m09m10.payments.empty_hint')" />
            @else
                <div class="relative overflow-x-auto">
                    <table class="sf-table">
                        <thead><tr>
                            @foreach (['time', 'description', 'amount', 'status', 'external_id'] as $c)
                                <th scope="col" @class(['!px-5' => $loop->first])>{{ __('m09m10.payments.cols.'.$c) }}</th>
                            @endforeach
                            <th scope="col"><span class="sr-only">{{ __('m09m10.common.actions') }}</span></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($transactions as $t)
                                @php
                                    $label = $t->status === 'confirmed' && $t->provider === 'manual' ? 'confirmed_manual' : $t->status;
                                    $color = ['pending' => 'amber', 'confirmed' => 'green', 'confirmed_manual' => 'green', 'failed' => 'red', 'refunded' => 'gray'][$label];
                                    $okRetry = $t->retries->firstWhere('status', 'confirmed');
                                @endphp
                                <tr>
                                    <td class="!px-5 text-muted whitespace-nowrap">{{ $when($t->occurred_at) }}</td>
                                    <td>{{ $t->description ?: ($t->invoice?->number ?? '—') }}@if ($t->invoice)<span class="block text-[11px] text-muted bidi-ltr text-right">{{ $t->invoice->number }}</span>@endif</td>
                                    <td class="font-display whitespace-nowrap">{{ \App\Support\M09M10\Display::money($t->amount, $t->currency, 2) }}</td>
                                    <td><span class="sf-badge badge-{{ $color }}">{{ $t->status === 'failed' && $t->failure_reason ? __('m09m10.payments.failed_reason', ['reason' => $t->failure_reason]) : __('m09m10.payments.statuses.'.$label) }}</span></td>
                                    <td class="text-xs bidi-ltr text-right">{{ $t->external_id }}</td>
                                    <td class="whitespace-nowrap text-xs text-muted">
                                        @if ($okRetry)
                                            {{ __('m09m10.payments.retried_ok', ['id' => $okRetry->external_id]) }}
                                        @elseif ($t->status === 'failed')
                                            @if ($canFinance && $gateway->isConnected())
                                                <form method="POST" action="{{ route('subscription.transactions.retry', $t) }}">@csrf<button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.payments.retry') }}</button></form>
                                            @else
                                                <x-action-button variant="secondary" size="sm" :disabled="true" :reason="$canFinance ? $gatewayReason : \App\Support\M09M10\Access::reason('finance')" reason-display="hidden">{{ __('m09m10.payments.retry') }}</x-action-button>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- سداد فاتورة مستحقة: عبر الموفر (معطّل حتى يُوصل) أو تسجيل سداد خارجي بمرجعه (تفويض مالي). --}}
        @if ($payableInvoices->isNotEmpty())
            <section id="pay" class="sf-card px-5 py-[18px]" aria-labelledby="m10-pay-h">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="m10-pay-h" class="font-display text-[15px] font-semibold">{{ __('m09m10.invoices.pay_remaining') }}</h2>
                        @unless ($gateway->isConnected())
                            <p class="mt-1 text-xs text-muted">{{ $gatewayReason }}</p>
                        @endunless
                    </div>
                    <x-action-button :disabled="! $gateway->isConnected()" :reason="$gatewayReason" reason-display="hidden">{{ __('m09m10.invoices.pay_remaining') }}</x-action-button>
                </div>
                @if ($canFinance)
                    {{-- تسجيل سداد تم خارج اللوحة بمرجعه: حقلان متحاذيان (التسمية فوق الحقل)، والزر في سطر مستقل. --}}
                    <form method="POST" x-data="{ inv: @js((string) ($prefInvoice?->id ?? $payableInvoices->first()->id)) }" :action="@js(url('/subscription/invoices')) + '/' + inv + '/payments'"
                          class="mt-4 pt-4 border-t border-[#EEEBE4] grid gap-x-4 gap-y-3 md:grid-cols-2 items-start">
                        @csrf
                        <h3 class="md:col-span-2 text-[13px] font-semibold text-ink">{{ __('fx-admin.billing.record_title') }}</h3>
                        <div class="space-y-1 min-w-0">
                            <label for="m10-pay-inv" class="sf-label">{{ __('m09m10.invoices.cols.number') }}</label>
                            <select id="m10-pay-inv" class="sf-input w-full" x-model="inv">
                                @foreach ($payableInvoices as $pi)
                                    {{-- عزل اتجاه كل جزء (FSI…PDI) داخل النص الأصلي للخيار حتى لا تنقلب «ج.م» إلى أول السطر. --}}
                                    <option value="{{ $pi->id }}">{{ "\u{2068}".$pi->number."\u{2069} — \u{2068}".\App\Support\M09M10\Display::money($pi->amount, $pi->currency, 2)."\u{2069}" }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-form-field name="reference" :label="__('m09m10.invoices.reference')" :hint="__('m09m10.invoices.reference_hint')" required maxlength="100" dir="ltr" class="min-w-0" />
                        <div class="md:col-span-2">
                            <button type="submit" class="sf-btn sf-btn-secondary">{{ __('m09m10.invoices.record_submit') }}</button>
                        </div>
                    </form>
                @else
                    <p class="mt-3 text-xs text-muted">{{ \App\Support\M09M10\Access::reason('finance') }}</p>
                @endif
            </section>
        @endif
    </div>

    <aside class="w-full xl:w-[340px] shrink-0 flex flex-col gap-4" aria-label="{{ __('m09m10.common.rules') }}">
        <x-m09m10.side-card :title="__('m09m10.payments.side.states_title')">
            <x-m09m10.kv :k="__('m09m10.payments.side.pending')">{{ __('m09m10.payments.side.pending_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.payments.side.confirmed')">{{ __('m09m10.payments.side.confirmed_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.payments.side.failed')">{{ __('m09m10.payments.side.failed_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.payments.side.refunded')">{{ __('m09m10.payments.side.refunded_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.payments.side.states_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.payments.side.retry_title')">
            <x-m09m10.kv :k="__('m09m10.payments.side.retry_owner')">{{ __('m09m10.payments.side.retry_owner_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.payments.side.retry_effect')">{{ __('m09m10.payments.side.retry_effect_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.payments.side.retry_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.payments.side.separation_title')">
            <x-m09m10.note>{{ __('m09m10.payments.side.separation_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
    </aside>
</div>
