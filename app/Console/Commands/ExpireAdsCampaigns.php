<?php

namespace App\Console\Commands;

use App\Models\AdsCampaign;
use App\Services\Ads\CampaignOpsService;
use Illuminate\Console\Command;

/** M07: الباقة لا تُجدد تلقائياً — الحملات النشطة/الموقوفة بعد end_at تصير «منتهية» (مع سجل تدقيق). */
class ExpireAdsCampaigns extends Command
{
    protected $signature = 'ads:expire-campaigns';

    protected $description = 'End active or paused ad campaigns whose run has finished (audited)';

    public function handle(CampaignOpsService $ops): int
    {
        $total = 0;
        foreach (AdsCampaign::whereIn('status', ['active', 'paused'])->distinct()->pluck('organization_id') as $orgId) {
            $total += $ops->expireDue((int) $orgId);
        }
        $this->info("Expired campaigns: {$total}");

        return self::SUCCESS;
    }
}
