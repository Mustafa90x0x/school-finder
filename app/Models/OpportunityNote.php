<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ملاحظة داخلية على الفرصة — لا تُرسل لولي الأمر (PDF ص 9). */
class OpportunityNote extends Model
{
    protected $fillable = ['organization_id', 'opportunity_id', 'body', 'created_by'];

    public function moduleCode(): string
    {
        return 'M02';
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
