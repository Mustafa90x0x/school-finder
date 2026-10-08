<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * C-3: حالة المعالجة منفصلة عن حالة التسليم.
     *
     * - `status` (موجود) يبقى حالة تسليم الرسالة الواحدة: submitted · delivered · read · failed.
     * - الاستفسار = صفّ جذر وارد (parent_id = null, direction = in)؛ رسائله اللاحقة صفوف أبناء.
     * - `processing_status` على الجذر وحده: new · in_progress · replied · closed. null لغير الجذور.
     * - «الانتظار» (الرد علينا / بانتظار ولي الأمر) لا يُخزَّن؛ يُشتق من آخر رسالة (InquiryService).
     *
     * التعبئة: كل جذر وارد ⇒ new، إلا إن كان له ابن صادر لم يفشل تسليمه ⇒ replied.
     */
    public function up(): void
    {
        // MySQL لا يلفّ DDL في معاملة: تشغيل سابق فشل في التعبئة يترك الأعمدة مضافةً دون أن يُسجَّل الترحيل.
        // لذلك كل خطوة هنا تتحقق قبل أن تُنفَّذ، فإعادة `php artisan migrate` تكمل من حيث توقف.
        $has = fn (string $column) => Schema::hasColumn('inquiries', $column);

        Schema::table('inquiries', function (Blueprint $table) use ($has) {
            if (! $has('processing_status')) {
                $table->string('processing_status', 20)->nullable()->after('status');
            }
            if (! $has('assigned_to')) {
                $table->foreignId('assigned_to')->nullable()->after('processing_status')->constrained('users')->nullOnDelete();
            }
            if (! $has('topic')) {
                $table->string('topic', 160)->nullable()->after('assigned_to');
            }
            if (! $has('processing_started_at')) {
                $table->timestamp('processing_started_at')->nullable()->after('topic');
            }
            if (! $has('replied_at')) {
                $table->timestamp('replied_at')->nullable()->after('processing_started_at');
            }
            if (! $has('closed_at')) {
                $table->timestamp('closed_at')->nullable()->after('replied_at');
            }
            if (! $has('closed_by')) {
                $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            }
        });

        if (! Schema::hasIndex('inquiries', ['organization_id', 'processing_status'])) {
            Schema::table('inquiries', fn (Blueprint $table) => $table->index(['organization_id', 'processing_status']));
        }

        // MySQL/MariaDB تُنشئ فهرساً لكل مفتاح أجنبي (assigned_to، parent_id)، فالفهرس الصريح هناك مكرر
        // ويستولي عليه المفتاح الأجنبي فلا يُسقط في down(). SQLite لا تفهرس المفاتيح الأجنبية، فيُضاف لها وحدها.
        if (! Schema::hasIndex('inquiries', ['assigned_to'])) {
            Schema::table('inquiries', fn (Blueprint $table) => $table->index('assigned_to'));
        }

        if (! Schema::hasIndex('inquiries', ['parent_id'])) {
            Schema::table('inquiries', fn (Blueprint $table) => $table->index('parent_id'));
        }

        // التعبئة (مكرّرة بأمان): الجذور الواردة ⇐ new، ثم ما له ابن صادر لم يفشل ⇐ replied.
        DB::table('inquiries')->whereNull('parent_id')->where('direction', 'in')->whereNull('processing_status')
            ->update(['processing_status' => 'new']);

        // MySQL يرفض UPDATE على جدول يقرأ منه الاستعلام الفرعي نفسه (خطأ 1093)،
        // فتُجمع المعرّفات أولاً ثم تُحدَّث على دفعات.
        $answered = DB::table('inquiries')
            ->whereNotNull('parent_id')
            ->where('direction', 'out')
            ->where('status', '!=', 'failed')
            ->distinct()
            ->pluck('parent_id')
            ->all();

        foreach (array_chunk($answered, 500) as $ids) {
            DB::table('inquiries')
                ->whereNull('parent_id')
                ->where('direction', 'in')
                ->whereIn('id', $ids)
                ->where('processing_status', 'new')
                ->update(['processing_status' => 'replied']);
        }
    }

    public function down(): void
    {
        // المفاتيح الأجنبية أولاً: MySQL قد يعيد استعمال فهرس assigned_to للمفتاح الأجنبي،
        // فإسقاط الفهرس قبله يفشل («needed in a foreign key constraint»).
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropForeign(['assigned_to']);
            $table->dropForeign(['closed_by']);
        });

        $hasOwn = fn (string $name) => Schema::hasIndex('inquiries', $name);
        $dropAssigned = $hasOwn('inquiries_assigned_to_index');
        $dropParent = $hasOwn('inquiries_parent_id_index');

        Schema::table('inquiries', function (Blueprint $table) use ($dropAssigned, $dropParent) {
            $table->dropIndex(['organization_id', 'processing_status']);
            if ($dropAssigned) {
                $table->dropIndex(['assigned_to']);
            }
            if ($dropParent) {
                $table->dropIndex(['parent_id']);
            }
            $table->dropColumn(['processing_status', 'assigned_to', 'topic', 'processing_started_at', 'replied_at', 'closed_at', 'closed_by']);
        });
    }
};
