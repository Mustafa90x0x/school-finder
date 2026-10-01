<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * بيانات أساسية إضافية لملف المؤسسة M06 — تُنشر للمعاينة بعد اكتمالها.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('tagline', 120)->nullable()->after('name');
            $table->string('license_no', 120)->nullable()->after('description');
            $table->text('about')->nullable()->after('description');
            $table->string('address', 255)->nullable()->after('locale');
            $table->string('website', 160)->nullable()->after('address');
            $table->string('phone', 40)->nullable()->after('website');
            $table->string('email', 120)->nullable()->after('phone');
            $table->string('accreditation', 160)->nullable()->after('email');
            $table->unsignedSmallInteger('founded_year')->nullable()->after('accreditation');
            $table->boolean('is_published')->default(false)->after('founded_year');
            $table->timestamp('published_at')->nullable()->after('is_published');
            $table->unsignedInteger('published_rev')->default(0)->after('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn([
                'tagline',
                'license_no',
                'about',
                'address',
                'website',
                'phone',
                'email',
                'accreditation',
                'founded_year',
                'is_published',
                'published_at',
                'published_rev',
            ]);
        });
    }
};