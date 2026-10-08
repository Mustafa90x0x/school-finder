<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * تقرير محفوظ (M08 S08): إعداد شاشة تقرير — الشاشة والمرشحات والفترة — لا نتائجها.
 *
 * @property array<string, mixed>|null $filters
 */
class SavedReport extends Model
{
    public const VISIBILITIES = ['private', 'team'];

    protected $fillable = ['organization_id', 'user_id', 'name', 'tab', 'filters', 'visibility', 'last_run_at', 'last_run_by'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'last_run_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M08';
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
