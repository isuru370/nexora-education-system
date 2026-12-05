<?php

namespace Tests\Feature\Web;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Payments list (/payments): page 2 and later. The totals are of the whole
 * list, not of the page shown.
 */
class PaymentHistoryPagesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    public function test_page_two_opens_and_totals_are_of_the_whole_list(): void
    {
        $this->buildInstitute();

        $payment = (array) DB::table('payments')->first();
        unset($payment['id'], $payment['active_month_lock']);
        for ($k = 1; $k <= 60; $k++) {
            DB::table('payments')->insert(array_merge($payment, [
                'receipt_number' => 'REC-9' . str_pad((string) $k, 5, '0', STR_PAD_LEFT),
                'local_uuid' => null,
                'paid_at' => now(),
                'payment_month' => now()->subMonths($k)->startOfMonth(),
                'payment_slot' => $k,
            ]));
        }
        $total = DB::table('payments')->whereNull('deleted_at')->whereDate('paid_at', now())->count();

        $this->actingAs($this->inst['admin']);
        $day = now()->toDateString();

        foreach ([1, 2, 3] as $page) {
            $response = $this->get("/payments?from={$day}&to={$day}&status=active&page={$page}")->assertOk();
            $this->assertSame($total, $response->viewData('summary')['total']);
        }
    }
}
