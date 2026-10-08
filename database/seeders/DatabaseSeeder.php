<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // الأدوار والصلاحيات بيانات مرجعية آمنة في كل بيئة (idempotent).
        $this->call([
            RolesAndPermissionsSeeder::class,
        ]);

        // Repair Phase 0 (DEP-09): البيانات التجريبية (مؤسسة وحسابات بكلمات
        // مرور معروفة وسجلات وهمية) لا تُزرع في الإنتاج أبداً. أول مؤسسة
        // ومدير في الإنتاج يُنشآن صراحةً بـ `php artisan app:bootstrap`.
        if (app()->environment('production')) {
            $this->command?->warn('Demo data skipped: APP_ENV=production. Use `php artisan app:bootstrap` to create the first organization and administrator.');

            return;
        }

        $this->call([
            DemoDataSeeder::class,
        ]);
    }
}
