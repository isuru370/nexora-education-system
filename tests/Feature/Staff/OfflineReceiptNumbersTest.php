<?php

namespace Tests\Feature\Staff;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Payments synced before offline receipts had their own column kept the
 * phone's OF- number as the receipt number: the migration gives them a REC
 * number (in the order paid) and keeps the OF number as the offline receipt.
 */
class OfflineReceiptNumbersTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    public function test_old_offline_receipts_get_rec_numbers_in_the_order_paid(): void
    {
        $this->buildInstitute();
        DB::table('payment_split_snapshots')->delete();
        DB::table('payments')->delete();

        $base = [
            'branch_id' => $this->inst['b1'], 'student_id' => $this->inst['s1'], 'student_class_enrollment_id' => $this->inst['e1'],
            'amount' => 2000, 'discount_amount' => 0, 'payment_method' => 'cash', 'mark_method' => 'qr_mobile',
            'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('payments')->insert([
            $base + ['receipt_number' => 'OF-A3F2-0002', 'offline_receipt_number' => null, 'paid_at' => '2026-10-13 15:10:00', 'payment_month' => '2026-10-01'],
            $base + ['receipt_number' => 'OF-A3F2-0001', 'offline_receipt_number' => null, 'paid_at' => '2026-10-13 15:00:00', 'payment_month' => '2026-09-01'],
            $base + ['receipt_number' => 'REC-000050', 'offline_receipt_number' => null, 'paid_at' => '2026-10-13 14:00:00', 'payment_month' => '2026-08-01'],
        ]);
        DB::table('receipt_counters')->delete();
        DB::table('receipt_counters')->insert(['last_number' => 50, 'created_at' => now(), 'updated_at' => now()]);

        $migration = require database_path('migrations/2026_12_02_000001_add_offline_receipts_and_offline_courses.php');
        (fn () => $this->giveRecNumbersToOfflineReceipts())->call($migration);

        $rows = DB::table('payments')->orderBy('paid_at')->get(['receipt_number', 'offline_receipt_number'])
            ->map(fn ($r) => [$r->receipt_number, $r->offline_receipt_number])->all();

        $this->assertSame([
            ['REC-000050', null],
            ['REC-000051', 'OF-A3F2-0001'],
            ['REC-000052', 'OF-A3F2-0002'],
        ], $rows);
    }
}
