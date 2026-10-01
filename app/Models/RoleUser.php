<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * تعيين عضو فريق على مؤسسة بدور معيّن ونطاق فروع (Access Scope).
 * الجدول الفعلي: role_user.
 */
class RoleUser extends Model
{
    protected $table = 'role_user';

    protected $fillable = [
        'organization_id',
        'user_id',
        'role_id',
        'branch_scope',
    ];

    protected function casts(): array
    {
        return [
            'branch_scope' => 'array',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * هل النطاق يشمل كل الفروع؟
     */
    public function coversAllBranches(): bool
    {
        return $this->branch_scope === null;
    }
}