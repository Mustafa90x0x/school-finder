<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * حجز المقعد كياناً مستقلاً (SeatReservation — ARCHITECTURE.md؛ لوحة التصميم M05 S02).
     *
     * لا حجز بلا طلب: كل صف مربوط بطلب صدر له قرار «قبول». المعادلة نفسها (SeatService)
     * تبقى تقرأ applications.seat_hold_until؛ هذا الجدول يحفظ رقم الحجز ودورة حياته
     * (فعّال · تحوّل إلى تسجيل · انتهى · أُلغي) والتمديد والتحرير بأسبابهما.
     */
    public function up(): void
    {
        Schema::create('seat_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 80)->nullable();
            $table->string('number', 30)->nullable();

            // active | converted | expired | released
            $table->string('status', 20)->default('active');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('original_ends_at')->nullable();

            $table->unsignedSmallInteger('extension_count')->default(0);
            $table->timestamp('extended_at')->nullable();
            $table->foreignId('extended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('extension_reason')->nullable();

            $table->timestamp('released_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('release_reason')->nullable();

            $table->timestamp('converted_at')->nullable();
            $table->string('registration_number', 40)->nullable();
            $table->timestamp('expired_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'status'], 'seat_holds_org_status_idx');
            $table->index(['application_id', 'starts_at'], 'seat_holds_app_start_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_holds');
    }
};
