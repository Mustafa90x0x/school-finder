<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** إصدار سياسة إعدادات (M11 S04): رقم + تاريخ سريان + لقطة القيم. */
class SettingVersion extends Model
{
    protected $fillable = ['organization_id', 'page', 'version', 'effective_from', 'snapshot', 'changed_keys', 'created_by'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'snapshot' => 'array',
            'changed_keys' => 'array',
            'version' => 'integer',
        ];
    }

    public function moduleCode(): string
    {
        return 'M11';
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
