<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M10 S05 (ص 61) — معاملات الدفع: «لكل معاملة معرف خارجي وحالة مؤكدة من المصدر».
     * الحالات: pending (أُرسلت للموفر ولم تُؤكد) · confirmed · failed (مع سبب) · refunded (مرتبطة بالأصل).
     * (provider, external_id) فريد: تكرار إشعار الموفر لا ينشئ دفعة ثانية.
     * retry_of_id: إعادة المحاولة معاملة جديدة بمعرف مستقل مرتبطة بالفاشلة، لا التزام ثانٍ على الفاتورة.
     */
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('retry_of_id')->nullable()->constrained('payment_transactions')->nullOnDelete();
            $table->foreignId('refund_of_id')->nullable()->constrained('payment_transactions')->nullOnDelete();
            $table->string('provider', 30);
            $table->string('external_id', 100);
            $table->string('status', 20)->default('pending')->index();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 4);
            $table->string('description', 255)->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'external_id']);
            $table->index(['organization_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
