<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* M06 S06 — الوصف البديل، والملف المرفوع (المسار والنوع والحجم) بدل الرابط الخارجي فقط. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_media', function (Blueprint $table) {
            $table->string('alt_text', 255)->nullable()->after('title');
            $table->string('file_path', 255)->nullable()->after('url');
            $table->string('mime', 80)->nullable()->after('file_path');
            $table->unsignedInteger('size_kb')->nullable()->after('mime');
        });
    }

    public function down(): void
    {
        Schema::table('organization_media', function (Blueprint $table) {
            $table->dropColumn(['alt_text', 'file_path', 'mime', 'size_kb']);
        });
    }
};
