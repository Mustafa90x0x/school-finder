<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\AuditLogService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Repair Phase 0 (DEP-09): أول تشغيل في الإنتاج بلا بيانات تجريبية.
 *
 * يُنشئ الأدوار والصلاحيات المرجعية، ثم مؤسسة واحدة ومديراً عاماً لها.
 * - لا يعمل تلقائياً أبداً (ليس في أي hook أو seeder أو جدولة).
 * - كلمة المرور تُدخل بإدخال مخفي مرتين فقط — لا خيار سطر أوامر لها
 *   (يبقى في سجل الـ shell) ولا تُطبع إطلاقاً.
 * - في الإنتاج يطلب تأكيداً (أو --force في وضع غير تفاعلي).
 * - يرفض إن وُجد البريد أو معرّف المؤسسة مسبقاً، فتكراره لا يغيّر شيئاً.
 */
class BootstrapApplication extends Command
{
    use ConfirmableTrait;

    protected $signature = 'app:bootstrap
        {--org-name= : Organization display name}
        {--org-slug= : Organization slug (lowercase letters, digits, dashes)}
        {--admin-name= : First administrator display name}
        {--admin-email= : First administrator email}
        {--force : Run in production without the confirmation prompt}';

    protected $description = 'Create roles/permissions, the first organization and its super-admin (no demo data)';

    public function handle(AuditLogService $audit): int
    {
        if (! $this->confirmToProceed('Application is in production: this creates the first organization and super-admin.')) {
            return self::FAILURE;
        }

        $orgName = trim((string) ($this->option('org-name') ?: $this->ask('Organization name')));
        $orgSlug = trim((string) ($this->option('org-slug') ?: $this->ask('Organization slug', Str::slug($orgName) ?: null)));
        $adminName = trim((string) ($this->option('admin-name') ?: $this->ask('Administrator name')));
        $adminEmail = Str::lower(trim((string) ($this->option('admin-email') ?: $this->ask('Administrator email'))));

        $password = (string) $this->secret('Administrator password (input hidden)');
        $confirmation = (string) $this->secret('Repeat the password');

        $validator = Validator::make([
            'org_name' => $orgName,
            'org_slug' => $orgSlug,
            'admin_name' => $adminName,
            'admin_email' => $adminEmail,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'org_name' => ['required', 'string', 'max:255'],
            'org_slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:organizations,slug'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        // رسائل التحقق لا تتضمن قيمة كلمة المرور.
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $this->call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        $roleId = Role::where('key', 'super-admin')->whereNull('organization_id')->value('id');
        if ($roleId === null) {
            $this->error('The super-admin role is missing after seeding roles and permissions.');

            return self::FAILURE;
        }

        [$organization, $admin] = DB::transaction(function () use ($orgName, $orgSlug, $adminName, $adminEmail, $password, $roleId, $audit) {
            $organization = Organization::create([
                'name' => $orgName,
                'slug' => $orgSlug,
                'status' => 'active',
                'timezone' => (string) config('app.timezone', 'Asia/Riyadh'),
                'locale' => 'ar',
            ]);

            $admin = User::create([
                'name' => $adminName,
                'email' => $adminEmail,
                'password' => $password,
                'locale' => 'ar',
                'is_active' => true,
                'must_change_password' => false,
                'organization_id' => $organization->id,
            ]);
            // أنشأه المشغّل بنفسه على الخادم: لا رابط تحقق يُرسل.
            $admin->forceFill(['email_verified_at' => now()])->save();

            RoleUser::create([
                'organization_id' => $organization->id,
                'user_id' => $admin->id,
                'role_id' => $roleId,
                'branch_scope' => null,
            ]);

            $audit->log('system.bootstrap', 'M09', $organization->getMorphClass(), $organization->id, null,
                ['organization' => $organization->slug, 'admin_user_id' => $admin->id], $admin->id, $organization->id);

            return [$organization, $admin];
        });

        $this->info("Created organization \"{$organization->slug}\" (id {$organization->id}) and super-admin user id {$admin->id}.");
        $this->line('Next: sign in, then add branches and team members from the dashboard.');

        return self::SUCCESS;
    }
}
