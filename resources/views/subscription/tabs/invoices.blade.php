{{--
    M10 S04 الفواتير (ص 60). البنود من البيانات الفعلية (اشتراك · بنود حملات مرتبطة)؛ الضرائب غير معرّفة → [حسب التعريف].
    «عرض» نسخة قابلة للطباعة؛ «تنزيل» PDF معطّل بسببه (لا مكتبة توليد). «دفع المتبقي» يذهب لوسائل الدفع حيث الدفع
    عبر الموفر معطّل حتى يُوصل، ويُسجَّل السداد الخارجي بمرجعه لصاحب التفويض المالي.
--}}
@php
    $period = fn ($i) => $i->period_start && $i->period_end
        ? $i->period_start->translatedFormat('j').' – '.$i->period_end->translatedFormat('j F Y')
        : '—';
    $money = fn ($v, $cur) => \App\Support\M09M10\Display::money($v, $cur, 2);
@endphp
<div class="flex flex-col xl:flex-row gap-5 items-start pt-5">
    <div class="flex-1 min-w-0 w-full">
        <section class="sf-card overflow-hidden" aria-labelledby="m10-inv-h">
            <h2 id="m10-inv-h" class="sr-only">{{ __('messages.subscription.tabs.invoices') }}</h2>
            <x-m09m10.strip>{{ __('m09m10.invoices.strip') }}</x-m09m10.strip>
            @if ($invoices->isEmpty())
                <x-state-empty icon="document" :title="__('m09m10.invoices.empty_title')" :hint="__('m09m10.invoices.empty_hint')" />
            @else
                @unless ($pdfAvailable)
                    <p id="m10-pdf-reason" class="px-5 py-2.5 text-xs text-muted border-b border-line">
                        {{ __('messages.ui.blocked_prefix') }} — {{ __('m09m10.invoices.download') }}: {{ __('m09m10.invoices.pdf_unavailable') }}
                    </p>
                @endunless
                <div class="relative overflow-x-auto">
                    <table class="sf-table">
                        <thead><tr>
                            <th scope="col" class="!px-5">{{ __('m09m10.invoices.cols.number') }}</th>
                            <th scope="col">{{ __('m09m10.invoices.cols.period') }}</th>
                            <th scope="col">{{ __('m09m10.invoices.cols.items') }}</th>
                            <th scope="col">{{ __('m09m10.invoices.cols.amount') }}</th>
                            <th scope="col">{{ __('m09m10.invoices.cols.status') }}</th>
                            <th scope="col">{{ __('m09m10.invoices.cols.due') }}</th>
                            <th scope="col"><span class="sr-only">{{ __('m09m10.common.actions') }}</span></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($invoices as $invoice)
                                @php $display = \App\Services\Billing\InvoicePresenter::displayStatus($invoice); @endphp
                                <tr @class(['bg-[#FAF8F4]' => $selected?->id === $invoice->id])>
                                    <td class="!px-5 font-semibold whitespace-nowrap"><bdi dir="ltr">{{ $invoice->number }}</bdi></td>
                                    <td class="text-xs whitespace-nowrap">{{ $period($invoice) }}</td>
                                    <td class="text-xs">{{ \App\Services\Billing\InvoicePresenter::itemsSummary($invoice) }}</td>
                                    <td class="font-display whitespace-nowrap">{{ $money($invoice->amount, $invoice->currency) }}</td>
                                    <td><span class="sf-badge badge-{{ \App\Services\Billing\InvoicePresenter::statusColor($display) }}">{{ __('m09m10.invoices.statuses.'.$display) }}</span></td>
                                    <td class="text-muted whitespace-nowrap">{{ $invoice->due_at?->translatedFormat('j F Y') ?? '—' }}</td>
                                    <td class="whitespace-nowrap">
                                        <div class="flex justify-end gap-1.5">
                                            <a href="{{ route('subscription.index', ['tab' => 'invoices', 'invoice' => $invoice->id]) }}#details" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.invoices.view') }}</a>
                                            @if ($pdfAvailable)
                                                <x-action-button variant="secondary" size="sm">{{ __('m09m10.invoices.download') }}</x-action-button>
                                            @else
                                                {{-- السبب ظاهر مرة واحدة فوق الجدول (#m10-pdf-reason) ويُربط بكل زر. --}}
                                                <x-action-button variant="secondary" size="sm" :disabled="true" aria-describedby="m10-pdf-reason" :title="__('m09m10.invoices.pdf_unavailable')">{{ __('m09m10.invoices.download') }}</x-action-button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <aside class="w-full xl:w-[340px] shrink-0 flex flex-col gap-4" aria-label="{{ __('m09m10.common.rules') }}">
        @if ($selected)
            @php
                $items = \App\Services\Billing\InvoicePresenter::items($selected);
                $due = in_array($selected->status, ['pending', 'overdue'], true);
                $paidTxns = $selected->transactions->where('status', 'confirmed');
            @endphp
            <x-m09m10.side-card id="details" :title="$due ? __('m09m10.invoices.details_due_title') : __('m09m10.invoices.details_title')">
                {{-- رقم الفاتورة سطرًا مستقلًا (عزل LTR) فلا ينكسر العنوان. --}}
                <div class="mt-0.5 text-xs text-muted whitespace-nowrap"><bdi dir="ltr">{{ $selected->number }}</bdi></div>
                @foreach ($items as $item)
                    <x-m09m10.kv :k="$item['label']">
                        <span class="whitespace-nowrap">{{ $item['amount'] !== null ? $money($item['amount'], $selected->currency) : '—' }}</span>
                    </x-m09m10.kv>
                @endforeach
                <x-m09m10.kv :k="__('m09m10.invoices.taxes')" :muted="true">{{ __('m09m10.invoices.taxes_pending') }}</x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.invoices.total')"><span class="whitespace-nowrap">{{ $money($selected->amount, $selected->currency) }}</span></x-m09m10.kv>
                @foreach ($paidTxns as $t)
                    <x-m09m10.note>{{ __('m09m10.invoices.paid_via', ['ref' => $t->external_id]) }}</x-m09m10.note>
                @endforeach
                <div class="mt-3 flex flex-col gap-2">
                    <a href="{{ route('subscription.invoices.show', $selected) }}" class="sf-btn sf-btn-secondary w-full">{{ __('m09m10.invoices.view') }} / {{ __('m09m10.invoices.print') }}</a>
                    @if ($due)
                        <a href="{{ route('subscription.index', ['tab' => 'payments', 'invoice' => $selected->id]) }}#pay" class="sf-btn sf-btn-primary w-full">{{ __('m09m10.invoices.pay_remaining') }}</a>
                    @endif
                </div>
            </x-m09m10.side-card>
        @endif
        <x-m09m10.side-card :title="__('m09m10.invoices.currency_title')">
            <x-m09m10.kv :k="__('m09m10.invoices.currency_label')">
                @if ($subscription?->plan?->currency)<span>{{ \App\Services\CurrencyService::name($subscription->plan->currency) }} ({{ \App\Services\CurrencyService::symbol($subscription->plan->currency) }})</span>@else<span class="text-muted font-normal">{{ __('m09m10.subscription.value_pending') }}</span>@endif
            </x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.invoices.currency_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.invoices.default_title')">
            <x-m09m10.note>{{ __('m09m10.invoices.default_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
    </aside>
</div>
