<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * الاشتراك والفوترة M10 — خمسة كيانات: الخطط، حدود الاستخدام، الاشتراك، الفواتير، وسائل الدفع.
     * الخطط العامة (is_global = 1) تُدار من البذرة وتُقرأ فقط؛ الخطط الخاصة بالمؤسسة قابلة للتعديل.
     */
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('key', 60)->unique();
            $table->text('description')->nullable();
            $table->decimal('price_monthly', 12, 2)->default(0);
            $table->decimal('price_annual', 12, 2)->default(0);
            $table->string('currency', 4)->default('SAR');
            $table->boolean('is_global')->default(false);
            $table->boolean('is_active')->default(true);

            // حدود الخطة نفسها.
            $table->integer('max_users')->nullable();
            $table->integer('max_branches')->nullable();
            $table->integer('max_leads')->nullable();
            $table->integer('max_visits')->nullable();
            $table->integer('max_applications')->nullable();
            $table->integer('max_seats')->nullable();
            $table->integer('max_campaigns')->nullable();
            $table->string('storage_mb', 20)->nullable();
            $table->json('features')->nullable();

            $table->unsignedInteger('sort')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('subscription_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->cascadeOnDelete();

            $table->integer('leads_used')->default(0);
            $table->integer('visits_used')->default(0);
            $table->integer('applications_used')->default(0);
            $table->integer('seats_used')->default(0);
            $table->integer('campaigns_used')->default(0);
            $table->timestamp('reset_at')->nullable();

            $table->timestamps();
            $table->unique(['organization_id', 'plan_id']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->cascadeOnDelete();

            $table->string('status', 20)->default('active')->index(); // trialing/active/past_due/canceled/expired
            $table->string('period', 12)->default('monthly'); // monthly/annual
            $table->boolean('auto_renew')->default(true);
            $table->integer('addon_seats')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('renews_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();

            $table->string('number', 40);
            $table->string('status', 20)->default('pending')->index(); // pending/paid/overdue/canceled
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('currency', 4)->default('SAR');
            $table->text('description')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();

            $table->timestamps();

            $table->unique(['organization_id', 'number']);
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();

            $table->string('provider', 20)->default('card'); // card/bank/stcpay/applepay
            $table->string('label', 80)->nullable();
            $table->string('holder_name', 120)->nullable();
            $table->string('masked', 40)->nullable();
            $table->boolean('is_default')->default(false);

            $table->timestamps();

            $table->index(['organization_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_limits');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('subscription_plans');
    }
};