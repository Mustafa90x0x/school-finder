<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حقل إضافي تضيفه المؤسسة فوق حقول نموذج التقديم الأساسية (M11 S04). */
class AdmissionFormField extends Model
{
    public const KINDS = ['text', 'long_text', 'number', 'date', 'list', 'yes_no', 'phone', 'email', 'attachment'];

    protected $fillable = ['organization_id', 'branch_id', 'name', 'kind', 'is_required', 'visible_to_guardian', 'note', 'sort', 'created_by'];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'visible_to_guardian' => 'boolean',
        ];
    }

    public function moduleCode(): string
    {
        return 'M11';
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
