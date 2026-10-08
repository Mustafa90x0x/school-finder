<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * C-1 (docs/PHASE_2_M02_IMPLEMENTATION.md §1): مرحلة CRM ونتيجة الفرصة محوران منفصلان.
     *
     * أعمدة مضافة فقط. العمود القديم `status` يبقى كما هو ويواصل الكتابة إليه كلٌّ من
     * ApplicationService وVisitService ومسار `PATCH /leads/{id}/status`، لأن /api/v1 يعيده
     * لعملاء قائمين. الربط بين المحورين صريح في OpportunityService، لا مُخمَّن هنا.
     *
     * التعبئة الأولية (أحادية الاتجاه، لا تحذف شيئاً):
     *   - converted  ⇐ للفرصة طلب فعليّ واحد على الأقل (أي حالة) — «لا تدخل الفرصة إلا بطلب أُنشئ».
     *   - وإلا: new→new · contacted→contacted · visit→visit_booked · غيرها→contacted.
     *   - rejected   ⇒ outcome = closed بسبب علامة 'legacy:status_rejected' (لا سبب مكتوب في البيانات القديمة).
     */
    public function up(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->string('crm_stage', 20)->default('new')->after('status');
            $table->string('outcome', 10)->default('open')->after('crm_stage');
            $table->string('close_reason', 500)->nullable()->after('outcome');
            $table->timestamp('closed_at')->nullable()->after('close_reason');
            $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            // حالة `status` القديمة قبل الإغلاق — تُستعاد عند إعادة الفتح فلا يضيع مسار /api/v1.
            $table->string('status_before_close', 20)->nullable()->after('closed_by');
            $table->timestamp('ready_at')->nullable()->after('status_before_close');
            $table->foreignId('ready_by')->nullable()->after('ready_at')->constrained('users')->nullOnDelete();

            $table->index(['organization_id', 'crm_stage']);
            $table->index(['organization_id', 'outcome']);
            $table->index(['organization_id', 'assigned_to']);
        });

        $converted = DB::table('applications')->select('opportunity_id')->distinct();

        DB::table('opportunities')->whereIn('id', $converted)->update(['crm_stage' => 'converted']);

        foreach (['new' => 'new', 'contacted' => 'contacted', 'visit' => 'visit_booked'] as $legacy => $stage) {
            DB::table('opportunities')->whereNotIn('id', $converted)->where('status', $legacy)->update(['crm_stage' => $stage]);
        }

        DB::table('opportunities')
            ->whereNotIn('id', $converted)
            ->whereNotIn('status', ['new', 'contacted', 'visit'])
            ->update(['crm_stage' => 'contacted']);

        DB::table('opportunities')->where('status', 'rejected')->update([
            'outcome' => 'closed',
            'close_reason' => 'legacy:status_rejected',
            'closed_at' => DB::raw('updated_at'),
        ]);
    }

    public function down(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'crm_stage']);
            $table->dropIndex(['organization_id', 'outcome']);
            $table->dropIndex(['organization_id', 'assigned_to']);
            $table->dropConstrainedForeignId('closed_by');
            $table->dropConstrainedForeignId('ready_by');
            $table->dropColumn(['crm_stage', 'outcome', 'close_reason', 'closed_at', 'status_before_close', 'ready_at']);
        });
    }
};
