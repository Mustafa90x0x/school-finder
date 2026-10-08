<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** نسخة محتوى إبداعي لحملة (M07 S03 · الإعداد). status: live · in_review · rejected · retired */
class AdsCampaignCreative extends Model
{
    protected $table = 'ads_campaign_creatives';

    protected $fillable = ['organization_id', 'campaign_id', 'label', 'headline', 'body', 'cta', 'image_path', 'status', 'version', 'created_by'];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdsCampaign::class, 'campaign_id');
    }

    public function moduleCode(): string
    {
        return 'M07';
    }
}
