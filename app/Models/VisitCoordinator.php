<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M03 S04 — منسق مواعيد في فرع: سعته المتزامنة وقبوله للمواعيد الجديدة. */
class VisitCoordinator extends Model
{
    protected $fillable = ['organization_id', 'branch_id', 'user_id', 'concurrent_capacity', 'accepting_new'];

    protected function casts(): array
    {
        return [
            'concurrent_capacity' => 'integer',
            'accepting_new' => 'boolean',
        ];
    }

    public function moduleCode(): string
    {
        return 'M03';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
