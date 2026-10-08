<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * «صلاحية مالية» (لوحة التصميم M05 S03/S04): اعتماد إصدار الرسوم وإتاحته للنشر،
     * واعتماد قواعد الخصم وربط الاستحقاقات. مفتاح صريح مستقل عن m05.record
     * (كـ m11.settings.manage) يُسند من «الفريق والصلاحيات».
     */
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        if (! DB::table('permissions')->where('key', 'm05.finance.manage')->exists()) {
            DB::table('permissions')->insert([
                'module' => 'M05',
                'key' => 'm05.finance.manage',
                'name' => 'الصلاحية المالية: اعتماد الرسوم والخصومات',
                'level' => 'record',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('key', 'm05.finance.manage')->delete();
    }
};
