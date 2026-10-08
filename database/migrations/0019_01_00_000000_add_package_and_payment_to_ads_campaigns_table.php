<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * معالج الحملة حسب تصميم M07 S03–S05:
     *  - الخطوة 2: صورة الإعلان ورابط الوجهة.
     *  - الخطوة 3: الباقة (Starter · Growth · Pro) والجدولة (حتى 7 أيام) والدفع أو طلب الموافقة المالية.
     * أعمدة مضافة فقط؛ budget/currency/channels القديمة تُملأ من الباقة حتى يبقى عقد /api/v1 كما هو.
     */
    public function up(): void
    {
        Schema::table('ads_campaigns', function (Blueprint $table) {
            $table->string('image_path', 255)->nullable()->after('cta');
            $table->string('landing_url', 255)->nullable()->after('image_path');
            $table->string('package', 20)->nullable()->after('landing_url');
            $table->foreignId('payment_method_id')->nullable()->after('package')->constrained('payment_methods')->nullOnDelete();
            $table->decimal('paid_amount', 12, 2)->nullable()->after('payment_method_id');
            $table->timestamp('paid_at')->nullable()->after('paid_amount');
            $table->foreignId('paid_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->after('paid_by')->constrained('invoices')->nullOnDelete();
            $table->timestamp('payment_requested_at')->nullable()->after('invoice_id');
            $table->foreignId('payment_requested_by')->nullable()->after('payment_requested_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ads_campaigns', function (Blueprint $table) {
            foreach (['payment_requested_by', 'invoice_id', 'paid_by', 'payment_method_id'] as $fk) {
                $table->dropConstrainedForeignId($fk);
            }
            $table->dropColumn(['image_path', 'landing_url', 'package', 'paid_amount', 'paid_at', 'payment_requested_at']);
        });
    }
};
