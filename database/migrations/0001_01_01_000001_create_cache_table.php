<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Repair Phase 0 (DEP-01): جدولا ذاكرة التخزين المؤقت لمخزن `database`.
 *
 * `config/cache.php` يجعل `database` المخزن الافتراضي (CACHE_STORE)، لكن
 * هيكل Laravel 12 القياسي لهذين الجدولين كان غائباً، فيفشل أول استخدام
 * للكاش (مثل محدِّد محاولات الدخول) بخطأ 500. هذا هو ملف Laravel القياسي
 * نفسه، مع حراسة `hasTable` حتى لا يفشل على قاعدة أُنشئ فيها الجدولان
 * يدوياً (php artisan cache:table) من قبل.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->bigInteger('expiration')->index();
            });
        }

        if (! Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->bigInteger('expiration')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
    }
};
