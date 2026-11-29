<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per class day payments (Payment Rules): a class can be paid by the day it
 * is held (e.g. Rs 250 a week) instead of by the month.
 *
 *  student_classes.payment_type  monthly (default) | per_day
 *  payments.class_schedule_id    the class day a per-day payment is for
 *  payments.payment_slot         0 for a monthly payment, the class day's id
 *                                for a per-day one: one active payment per
 *                                enrollment + month + slot (monthly: one per
 *                                month, as before; per day: one per day)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_classes', function (Blueprint $table) {
            $table->string('payment_type', 20)->default('monthly')->after('is_ongoing');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('class_schedule_id')->nullable()->after('payment_month')
                ->constrained('class_schedules')->nullOnDelete();
            $table->unsignedBigInteger('payment_slot')->default(0)->after('class_schedule_id');
        });

        // the new key first: the foreign key on the enrollment keeps an index
        Schema::table('payments', function (Blueprint $table) {
            $table->unique(
                ['student_class_enrollment_id', 'payment_month', 'payment_slot', 'active_month_lock'],
                'unique_enrollment_month_slot_payment_active'
            );
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('unique_enrollment_month_payment_active');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unique(
                ['student_class_enrollment_id', 'payment_month', 'active_month_lock'],
                'unique_enrollment_month_payment_active'
            );
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('unique_enrollment_month_slot_payment_active');
            $table->dropConstrainedForeignId('class_schedule_id');
            $table->dropColumn('payment_slot');
        });

        Schema::table('student_classes', function (Blueprint $table) {
            $table->dropColumn('payment_type');
        });
    }
};
