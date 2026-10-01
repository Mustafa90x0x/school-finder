<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'locale',
        'is_active',
        'must_change_password',
        'organization_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            // بلا cast كان `1`/`0` يمرّ إلى الحمولة كعدد، فيقرأ العميل
            // `must_change_password` عدداً لا منطقاً.
            'must_change_password' => 'boolean',
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function roleAssignments()
    {
        return $this->hasMany(RoleUser::class);
    }

    public function assignedOpportunities()
    {
        return $this->hasMany(Opportunity::class, 'assigned_to');
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_user')
            ->withPivot('organization_id', 'branch_scope');
    }

    /** رموز الواجهة البرمجية الصادرة لهذا المستخدم. */
    public function apiTokens()
    {
        return $this->hasMany(ApiToken::class);
    }

    /**
     * هل يملك المستخدم أياً من الأدوار المحددة؟
     */
    public function hasRole(string|array $keys): bool
    {
        $keys = (array) $keys;

        return $this->roles()->whereIn('key', $keys)->exists();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(['super-admin']);
    }
}