<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * C-2: الفرصة قد تكون ناقصة (بلا عام دراسي أو صف) — «السجل يُسمح بأن يكون ناقصًا،
     * لكن العبور لا يبدأ بناقص» (PDF ص 9). العام يُشترط عند «وسم جاهزًا للتقديم»
     * (OpportunityService::markReady) وعند أول حفظ للطلب (ApplicationService::createDraft).
     *
     * القيد الأجنبي على academic_year_id باقٍ؛ تُرفع NOT NULL وحدها.
     */
    public function up(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->foreignId('academic_year_id')->nullable()->change();
            $table->string('grade', 40)->nullable()->change();
        });
    }

    /**
     * عكسي ما دامت كل الفرص مكتملة. وجود فرصة بلا عام أو صف يوقف التراجع برسالة صريحة
     * بدل أن يحذف بيانات أو يملأها بقيم مخترعة.
     */
    public function down(): void
    {
        $incomplete = DB::table('opportunities')->whereNull('academic_year_id')->orWhereNull('grade')->count();

        if ($incomplete > 0) {
            throw new RuntimeException("Cannot restore NOT NULL: {$incomplete} opportunities have no academic year or grade. Complete them first.");
        }

        Schema::table('opportunities', function (Blueprint $table) {
            $table->foreignId('academic_year_id')->nullable(false)->change();
            $table->string('grade', 40)->nullable(false)->change();
        });
    }
};
