<x-card :title="__('messages.subscription.tabs.invoices')">
    <div class="mb-4">
        <p class="text-xs text-muted">{{ __('messages.subscription.invoices_hint') }}</p>
    </div>

    @if ($errors->has('invoice_form'))
        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('invoice_form') }}</div>
    @endif

    @if ($invoices->isEmpty())
        <x-state-empty icon="document" :hint="__('messages.subscription.no_invoices')" />
    @else
        <div class="rounded-xl border border-[#E3DFD6] overflow-hidden">
            <div class="overflow-x-auto">
                <table class="sf-table w-full">
                    <thead>
                        <tr>
                            <th>{{ __('messages.subscription.col_number') }}</th>
                            <th>{{ __('messages.subscription.col_description') }}</th>
                            <th class="text-end">{{ __('messages.subscription.col_amount') }}</th>
                            <th>{{ __('messages.subscription.col_due') }}</th>
                            <th>{{ __('messages.subscription.col_status') }}</th>
                            <th class="text-end">{{ __('messages.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td class="bidi-ltr font-medium text-ink">{{ $invoice->number }}</td>
                                <td>
                                    <div class="text-ink">{{ $invoice->description }}</div>
                                    <div class="text-[11px] text-muted">{{ $invoice->subscription?->plan?->name ?? '—' }}</div>
                                </td>
                                <td class="text-end bidi-ltr tabular-nums">
                                    {{ Number::format((float) $invoice->amount) }} {{ $invoice->currency }} ({{ \App\Services\CurrencyService::symbol($invoice->currency) }})
                                </td>
                                <td class="tabular-nums bidi-ltr text-muted">{{ optional($invoice->due_at)->format('Y-m-d') }}</td>
                                <td>
                                    <span class="sf-badge {{ $invoice->status === 'paid' ? 'badge-teal' : ($invoice->status === 'pending' ? 'badge-amber' : 'badge-gray') }}">
                                        {{ __('messages.subscription.invoice_statuses.' . $invoice->status) }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    @if ($invoice->status === 'pending')
                                        <form method="POST" action="{{ route('subscription.invoices.pay', $invoice) }}">
                                            @csrf
                                            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                                                <x-icon name="check" class="w-4 h-4" />
                                                {{ __('messages.subscription.pay') }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-[11px] text-muted bidi-ltr tabular-nums">{{ optional($invoice->paid_at)->format('Y-m-d') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-card>