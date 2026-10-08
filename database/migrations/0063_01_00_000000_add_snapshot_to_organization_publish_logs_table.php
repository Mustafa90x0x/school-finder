<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M06 S10 — كل إصدار منشور يحفظ محتواه (لقطة) وملخص تغييراته، فتصبح المعاينة والمقارنة
 * والاستعادة ممكنة دون حذف ما بين الإصدارات. source_rev = الإصدار المستعاد منه.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_publish_logs', function (Blueprint $table) {
            $table->longText('snapshot')->nullable()->after('note');
            $table->text('changes_summary')->nullable()->after('snapshot');
            $table->unsignedInteger('source_rev')->nullable()->after('changes_summary');
        });
    }

    public function down(): void
    {
        Schema::table('organization_publish_logs', function (Blueprint $table) {
            $table->dropColumn(['snapshot', 'changes_summary', 'source_rev']);
        });
    }
};
