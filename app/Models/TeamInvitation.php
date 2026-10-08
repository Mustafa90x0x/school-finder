<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * دعوة عضو — M09 S01. لا تمنح صلاحية قبل قبولها: الدور والنطاق محفوظان هنا،
 * ولا يُنشأ مستخدم ولا role_user إلا عند القبول (TeamInvitationService::accept).
 */
class TeamInvitation extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'email',
        'locale',
        'role_id',
        'branch_scope',
        'token_hash',
        'status',
        'invited_by',
        'accepted_user_id',
        'send_count',
        'last_sent_at',
        'expires_at',
        'accepted_at',
        'revoked_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'branch_scope' => 'array',
            'send_count' => 'integer',
            'last_sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function inviter()
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /** منتهية فقط إن ضُبطت مدة صلاحية؛ مدة الصلاحية نفسها قرار منصة معلق. */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
