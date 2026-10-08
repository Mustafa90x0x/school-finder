<?php

namespace Tests\Feature\m09m10;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Feature\Api\ApiTestCase;

/** أرضية اختبارات M09/M10 (لوحة التصميم ص 53–61). */
abstract class M09M10TestCase extends ApiTestCase
{
    /**
     * عضو في المؤسسة المزروعة (أو غيرها) بدور مخصص يحمل المفاتيح المعطاة فقط.
     *
     * @param  array<int, string>  $keys
     * @param  array<int, int>|null  $branches  null = كل الفروع
     */
    protected function member(array $keys, ?array $branches = null, ?Organization $org = null, string $name = 'عضو اختبار'): User
    {
        $org ??= $this->primaryOrg();
        $tag = Str::lower(Str::random(8));

        $user = User::create([
            'name' => $name,
            'email' => "m09-{$tag}@example.test",
            'password' => 'password',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $role = Role::create([
            'organization_id' => $org->id,
            'name' => 'Role '.$tag,
            'key' => 'role-'.$tag,
            'is_system' => false,
        ]);
        $role->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id'));

        RoleUser::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'branch_scope' => $branches === null ? null : array_map('strval', $branches),
        ]);

        return $user;
    }

    protected function otherOrg(): Organization
    {
        return Organization::create([
            'name' => 'مؤسسة منافسة',
            'slug' => 'rival-'.Str::lower(Str::random(6)),
            'status' => 'active',
            'timezone' => 'Asia/Riyadh',
            'locale' => 'ar',
        ]);
    }

    protected function superAdmin(): User
    {
        return $this->primaryAdmin();
    }
}
