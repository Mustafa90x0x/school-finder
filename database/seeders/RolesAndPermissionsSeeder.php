<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionScopeService;
use Illuminate\Database\Seeder;

/**
 * كتالوج الصلاحيات والأدوار الأساسية.
 * الموديولات: M01..M12. مستويات الصلاحية: screen / record / link / export / document.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $levels = ['screen', 'record', 'link', 'export', 'document'];

        foreach (config('schoolfinder.modules', []) as $code => $module) {
            foreach ($levels as $level) {
                $name = match ($level) {
                    'screen' => 'عرض موديول %s',
                    'record' => 'الوصول لسجلات %s',
                    'link' => 'فتح سجلات %s من الروابط',
                    'export' => 'تصدير بيانات %s',
                    'document' => 'إدارة مستندات %s',
                    default => '%s',
                };

                Permission::updateOrCreate(
                    ['key' => PermissionScopeService::permissionKey($code, $level)],
                    [
                        'module' => $code,
                        'name' => sprintf($name, $module['name']),
                        'level' => $level,
                    ]
                );
            }
        }

        // صلاحيات إدارية خاصة — M09 و M11.
        foreach ([
            'm09.roles.manage' => ['module' => 'M09', 'name' => 'إدارة الأدوار', 'level' => 'record'],
            'm09.members.manage' => ['module' => 'M09', 'name' => 'إدارة الأعضاء', 'level' => 'record'],
            'm09.scope.manage' => ['module' => 'M09', 'name' => 'إدارة نطاق الوصول', 'level' => 'record'],
            'm09.audit.view' => ['module' => 'M09', 'name' => 'عرض سجل التدقيق', 'level' => 'record'],
            'm11.settings.manage' => ['module' => 'M11', 'name' => 'إدارة الإعدادات', 'level' => 'record'],
        ] as $key => $attrs) {
            Permission::updateOrCreate(['key' => $key], $attrs);
        }

        // دور النظام: مدير عام — يملك كل الصلاحيات.
        $superAdmin = Role::firstOrCreate(
            ['key' => 'super-admin', 'organization_id' => null],
            [
                'name' => 'مدير عام',
                'description' => 'دور النظام: وصول كامل لكل الموديولات.',
                'is_system' => true,
            ]
        );
        $superAdmin->permissions()->sync(Permission::pluck('id'));

        // دور تجريبي: مدير قبول — يوضح نقص الصلاحية في موديولات أخرى.
        $admissions = Role::firstOrCreate(
            ['key' => 'admissions-manager', 'organization_id' => null],
            [
                'name' => 'مدير القبول',
                'description' => 'دور تجريبي لصلاحيات التقديم والقبول فقط.',
                'is_system' => true,
            ]
        );
        $admissions->permissions()->sync(
            Permission::whereIn('key', [
                'm01.screen',
                'm02.screen', 'm02.record',
                'm03.screen', 'm03.record',
                'm04.screen', 'm04.record',
                'm05.screen',
            ])->pluck('id')
        );
    }
}