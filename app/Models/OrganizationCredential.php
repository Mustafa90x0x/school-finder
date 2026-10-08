<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** M06 — شهادة أو اعتماد يُعرض ببياناته وإثباته؛ verified_at لا يكتبه إلا طرف التوثيق. */
class OrganizationCredential extends Model
{
    protected $fillable = [
        'organization_id',
        'title',
        'issuer',
        'expires_at',
        'proof_url',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'date',
            'verified_at' => 'datetime',
        ];
    }

    public function moduleCode(): string
    {
        return 'M06';
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}
