<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M06 S08 — الفرع، الرد العام باسم المؤسسة، وطلب مراجعة محتوى مخالف.
 * المؤسسة لا تغيّر التقييم ولا تحذف المراجعة؛ طلب المراجعة يُرفع لطرف الإشراف.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_reviews', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('organization_id')->constrained()->nullOnDelete();
            $table->text('reply_text')->nullable()->after('comment');
            $table->timestamp('replied_at')->nullable()->after('reply_text');
            $table->foreignId('replied_by')->nullable()->after('replied_at')->constrained('users')->nullOnDelete();
            $table->text('flag_reason')->nullable()->after('replied_by');
            $table->timestamp('flagged_at')->nullable()->after('flag_reason');
            $table->foreignId('flagged_by')->nullable()->after('flagged_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('organization_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('replied_by');
            $table->dropConstrainedForeignId('flagged_by');
            $table->dropColumn(['reply_text', 'replied_at', 'flag_reason', 'flagged_at']);
        });
    }
};
