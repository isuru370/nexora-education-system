<?php

use App\Services\Web\Receipt\ReceiptNumberService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Offline receipts: a payment taken offline gets a normal receipt number
 *    (REC-...) when it reaches the server; the number printed on the phone
 *    (OF-A3F2-0007) is kept in offline_receipt_number. Payments synced
 *    before this get their REC number now (in the order they were paid).
 *
 * 2. Courses offline (staff app): course attendance / payments / enrollments
 *    recorded on the phone carry a local_uuid, so a sync is safe to repeat.
 */
return new class extends Migration
{
    private const RECEIPT_TABLES = ['payments', 'admission_payments', 'course_payments'];

    public function up(): void
    {
        foreach (self::RECEIPT_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('offline_receipt_number', 50)->nullable()->after('receipt_number');
                $table->index('offline_receipt_number');
            });
        }

        Schema::table('course_payments', function (Blueprint $table) {
            $table->uuid('local_uuid')->nullable()->unique()->after('receipt_number');
        });

        Schema::table('course_attendances', function (Blueprint $table) {
            $table->uuid('local_uuid')->nullable()->unique()->after('mark_method');
        });

        Schema::table('offline_sync_items', function (Blueprint $table) {
            // attendance | payment | student | enrollment | course_attendance | course_payment | course_enrollment
            $table->string('type', 32)->change();
            $table->foreignId('course_attendance_id')->nullable()->after('student_class_enrollment_id')->constrained('course_attendances')->nullOnDelete();
            $table->foreignId('course_payment_id')->nullable()->after('course_attendance_id')->constrained('course_payments')->nullOnDelete();
            $table->foreignId('course_enrollment_id')->nullable()->after('course_payment_id')->constrained('course_enrollments')->nullOnDelete();
        });

        $this->giveRecNumbersToOfflineReceipts();
    }

    public function down(): void
    {
        Schema::table('offline_sync_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('course_enrollment_id');
            $table->dropConstrainedForeignId('course_payment_id');
            $table->dropConstrainedForeignId('course_attendance_id');
        });

        Schema::table('course_attendances', function (Blueprint $table) {
            $table->dropUnique(['local_uuid']);
            $table->dropColumn('local_uuid');
        });

        Schema::table('course_payments', function (Blueprint $table) {
            $table->dropUnique(['local_uuid']);
            $table->dropColumn('local_uuid');
        });

        // the REC numbers given stay (receipt numbers are not reused)
        foreach (self::RECEIPT_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['offline_receipt_number']);
                $table->dropColumn('offline_receipt_number');
            });
        }
    }

    /** OF-... receipts saved before: OF number -> offline column, a new REC number. */
    private function giveRecNumbersToOfflineReceipts(): void
    {
        $numbers = app(ReceiptNumberService::class);

        foreach (['payments', 'admission_payments'] as $name) {
            $rows = DB::table($name)
                ->where('receipt_number', 'like', 'OF-%')
                ->orderBy('paid_at')
                ->orderBy('id')
                ->get(['id', 'receipt_number']);

            foreach ($rows as $row) {
                DB::transaction(function () use ($name, $row, $numbers) {
                    DB::table($name)->where('id', $row->id)->update([
                        'offline_receipt_number' => $row->receipt_number,
                        'receipt_number' => $numbers->generate(),
                    ]);
                });
            }
        }
    }
};
