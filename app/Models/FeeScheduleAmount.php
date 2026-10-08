<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeScheduleAmount extends Model
{
    protected $table = 'fee_schedule_amounts';

    protected $fillable = ['fee_schedule_item_id', 'branch_id', 'grade', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(FeeScheduleItem::class, 'fee_schedule_item_id');
    }
}
