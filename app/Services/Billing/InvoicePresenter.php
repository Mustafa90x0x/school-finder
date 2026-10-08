<?php

namespace App\Services\Billing;

use App\Models\Invoice;

/**
 * عرض الفاتورة — M10 S04 (ص 60). البنود من البيانات الفعلية فقط:
 *  - بند «اشتراك» إن ارتبطت الفاتورة باشتراك.
 *  - بند «حملة» لكل حملة تشير إليها (ads_campaigns.invoice_id) — مستقل ومرتبط بحملته.
 * الضرائب والرسوم غير معرّفة في النظام → «[حسب التعريف]» (قرار معلق).
 */
class InvoicePresenter
{
    /**
     * @return array<int, array{type:string, label:string, amount:float|null, campaign_id?:int}>
     */
    public static function items(Invoice $invoice): array
    {
        $items = [];
        $campaigns = $invoice->relationLoaded('campaigns') ? $invoice->campaigns : $invoice->campaigns()->get();
        $campaignTotal = (float) $campaigns->sum(fn ($c) => (float) ($c->paid_amount ?? 0));

        if ($invoice->subscription_id !== null) {
            $items[] = [
                'type' => 'subscription',
                'label' => __('m09m10.invoices.item_subscription', ['plan' => $invoice->subscription?->plan?->display_name ?? '—']),
                'amount' => max(0, (float) $invoice->amount - $campaignTotal),
            ];
        }

        foreach ($campaigns as $campaign) {
            $items[] = [
                'type' => 'campaign',
                'label' => __('m09m10.invoices.item_campaign', ['name' => $campaign->name]),
                'amount' => $campaign->paid_amount !== null ? (float) $campaign->paid_amount : null,
                'campaign_id' => $campaign->id,
            ];
        }

        if ($items === []) {
            $items[] = ['type' => 'other', 'label' => $invoice->description ?: '—', 'amount' => (float) $invoice->amount];
        }

        return $items;
    }

    public static function itemsSummary(Invoice $invoice): string
    {
        return collect(self::items($invoice))->pluck('type')->unique()
            ->map(fn ($t) => __('m09m10.invoices.item_types.'.$t))->implode(' + ');
    }

    /**
     * حالة العرض: pending بعد الاستحقاق = «متأخرة»؛ مدفوعة بعد معاملة فاشلة = «متعثرة ثم سُددت».
     */
    public static function displayStatus(Invoice $invoice): string
    {
        if ($invoice->status === 'paid') {
            $hadFailure = $invoice->relationLoaded('transactions')
                ? $invoice->transactions->contains('status', 'failed')
                : $invoice->transactions()->where('status', 'failed')->exists();

            return $hadFailure ? 'paid_after_failure' : 'paid';
        }

        if ($invoice->status === 'pending' && $invoice->due_at && $invoice->due_at->isPast()) {
            return 'overdue';
        }

        return in_array($invoice->status, ['pending', 'overdue', 'canceled'], true) ? $invoice->status : 'pending';
    }

    public static function statusColor(string $display): string
    {
        return match ($display) {
            'paid' => 'green',
            'pending' => 'amber',
            'overdue' => 'red',
            default => 'gray',
        };
    }
}
