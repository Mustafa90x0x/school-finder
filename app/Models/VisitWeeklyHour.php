<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** M03 S04 — ساعات العمل الأسبوعية ليوم واحد في فرع. */
class VisitWeeklyHour extends Model
{
    protected $fillable = ['organization_id', 'branch_id', 'weekday', 'is_open', 'opens_at', 'closes_at'];

    protected function casts(): array
    {
        return ['is_open' => 'boolean'];
    }

    public function moduleCode(): string
    {
        return 'M03';
    }
}
