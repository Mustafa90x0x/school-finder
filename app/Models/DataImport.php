<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** عملية استيراد CSV (M11 S10) — معاينة قبل الكتابة. */
class DataImport extends Model
{
    public const ENTITIES = ['leads', 'applications', 'branches'];

    protected $fillable = [
        'organization_id', 'user_id', 'entity', 'filename', 'status',
        'total_rows', 'valid_rows', 'rejected_rows', 'imported_rows',
        'headers', 'mapping', 'mapping_confirmed', 'rows', 'row_errors', 'committed_at',
    ];

    protected $hidden = ['rows'];

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'mapping' => 'array',
            'rows' => 'array',
            'row_errors' => 'array',
            'mapping_confirmed' => 'boolean',
            'committed_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M11';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
