<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** لقطة من حملة قبل تعديل جوهري بعد الإطلاق (M07). */
class AdsCampaignVersion extends Model
{
    protected $table = 'ads_campaign_versions';

    protected $fillable = ['organization_id', 'campaign_id', 'version', 'section', 'snapshot', 'changes', 'created_by'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'changes' => 'array', 'version' => 'integer'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdsCampaign::class, 'campaign_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
