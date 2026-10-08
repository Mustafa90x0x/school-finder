{{-- عرض فاتورة قابل للطباعة (M10 S04 «عرض») — من البيانات الفعلية فقط. --}}
@php $money = fn ($v) => \App\Support\M09M10\Display::money($v, $invoice->currency, 2); @endphp
<x-app-layout :active="'M10'" title="{{ $invoice->number }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => __('messages.module.M10'), 'url' => route('subscription.index', ['tab' => 'invoices'])],
        ['label' => $invoice->number],
    ]">
    <x-slot name="header">
        <x-page-header :title="$invoice->number">
            <x-slot name="actions">
                <a href="{{ route('subscription.index', ['tab' => 'invoices', 'invoice' => $invoice->id]) }}" class="sf-btn sf-btn-secondary print:hidden">{{ __('m09m10.invoices.back') }}</a>
                <button type="button" class="sf-btn sf-btn-primary print:hidden" onclick="window.print()">{{ __('m09m10.invoices.print') }}</button>
            </x-slot>
        </x-page-header>
    </x-slot>
    <div class="px-4 lg:px-8 pb-8">
        <section class="sf-card max-w-3xl px-6 py-6">
            <div class="flex flex-wrap justify-between gap-4">
                <div>
                    <div class="font-display text-lg font-semibold">{{ $organization?->name }}</div>
                    <div class="text-xs text-muted bidi-ltr text-right">{{ $invoice->number }}</div>
                </div>
                <span class="sf-badge badge-{{ \App\Services\Billing\InvoicePresenter::statusColor($display) }} h-fit">{{ __('m09m10.invoices.statuses.'.$display) }}</span>
            </div>
            <div class="mt-4">
                <x-m09m10.kv :k="__('m09m10.invoices.cols.period')">{{ $invoice->period_start ? $invoice->period_start->translatedFormat('j F Y').' – '.$invoice->period_end?->translatedFormat('j F Y') : '—' }}</x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.invoices.issued')">{{ $invoice->issued_at?->translatedFormat('j F Y') ?? '—' }}</x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.invoices.cols.due')">{{ $invoice->due_at?->translatedFormat('j F Y') ?? '—' }}</x-m09m10.kv>
                @if ($invoice->paid_at)<x-m09m10.kv :k="__('m09m10.invoices.paid_at')">{{ $invoice->paid_at->translatedFormat('j F Y') }}</x-m09m10.kv>@endif
            </div>
            <h2 class="mt-5 text-sm font-semibold">{{ __('m09m10.invoices.cols.items') }}</h2>
            @foreach ($items as $item)
                <x-m09m10.kv :k="$item['label']"><span class="whitespace-nowrap">{{ $item['amount'] !== null ? $money($item['amount']) : '—' }}</span></x-m09m10.kv>
            @endforeach
            <x-m09m10.kv :k="__('m09m10.invoices.taxes')" :muted="true">{{ __('m09m10.invoices.taxes_pending') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.invoices.total')"><span class="whitespace-nowrap">{{ $money($invoice->amount) }}</span></x-m09m10.kv>
            @foreach ($invoice->transactions->where('status', 'confirmed') as $t)
                <x-m09m10.note>{{ __('m09m10.invoices.paid_via', ['ref' => $t->external_id]) }}</x-m09m10.note>
            @endforeach
            <x-m09m10.note>{{ __('m09m10.invoices.currency_note') }}</x-m09m10.note>
        </section>
    </div>
</x-app-layout>
