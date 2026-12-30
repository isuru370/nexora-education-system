<?php

namespace Tests\Feature\Web;

use App\Models\CashSession;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Cash closing (feature "cash_closing"): a cashier opens the drawer with a
 * float, money in / out they record is added up, they count the notes and
 * close it, and an admin receives the cash.
 */
class CashClosingTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $receipt = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 08:00:00');
        $this->buildInstitute();
        Features::set('cash_closing', true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Features::flush();
        parent::tearDown();
    }

    private function cashierPays(float $amount, string $method = 'cash'): void
    {
        $i = $this->inst;
        DB::table('payments')->insert([
            'branch_id' => $i['b1'], 'student_id' => DB::table('students')->value('id'), 'student_class_enrollment_id' => $i['e1'],
            'user_id' => $i['cashier']->id, 'amount' => $amount, 'paid_at' => now(), 'payment_month' => '2026-12-01',
            'payment_method' => $method, 'status' => 'completed', 'receipt_number' => 'CC' . (++$this->receipt),
            'payment_slot' => 800000 + $this->receipt, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function cashierSpends(float $amount): void
    {
        DB::table('institute_payments')->insert([
            'branch_id' => $this->inst['b1'], 'amount' => $amount, 'payment_date' => now()->toDateString(), 'reason' => 'Tea',
            'payment_type' => 'expense', 'status' => 'paid', 'user_id' => $this->inst['cashier']->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function open(float $float = 1000)
    {
        return $this->actingAs($this->inst['cashier'])->post('/cash-closing/open', [
            'branch_id' => $this->inst['b1'], 'opening_float' => $float,
        ]);
    }

    public function test_hidden_when_the_feature_is_off(): void
    {
        Features::set('cash_closing', false);

        $this->actingAs($this->inst['cashier'])->get('/cash-closing')->assertNotFound();
    }

    public function test_cashier_opens_takes_money_counts_and_closes(): void
    {
        $this->open(1000)->assertSessionHas('success');
        $this->actingAs($this->inst['cashier'])->get('/cash-closing')->assertOk()->assertSee('Count and close');

        Carbon::setTestNow('2026-12-30 10:00:00');
        $this->cashierPays(2000);
        $this->cashierPays(1500);
        $this->cashierPays(3000, 'bank_transfer');   // not in the drawer
        $this->cashierSpends(500);

        $session = CashSession::firstOrFail();

        // 1000 + 3500 - 500 = 4000: 3 x 1000 + 2 x 500
        $this->actingAs($this->inst['cashier'])->post("/cash-closing/{$session->id}/close", [
            'counts' => [1000 => 3, 500 => 2],
        ])->assertSessionHas('success');

        $session->refresh();
        $this->assertSame('closed', $session->status);
        $this->assertSame(4000.0, (float) $session->expected_cash);
        $this->assertSame(4000.0, (float) $session->counted_cash);
        $this->assertSame(0.0, (float) $session->difference);
        $this->assertSame(3000.0, (float) $session->lines['non_cash']['bank_transfer']);
    }

    public function test_a_difference_needs_a_reason(): void
    {
        $this->open(0);
        $this->cashierPays(2000);
        $session = CashSession::firstOrFail();

        $this->actingAs($this->inst['cashier'])->post("/cash-closing/{$session->id}/close", ['counts' => [1000 => 1]])
            ->assertSessionHas('error');
        $this->assertSame('open', $session->fresh()->status);

        $this->actingAs($this->inst['cashier'])->post("/cash-closing/{$session->id}/close", [
            'counts' => [1000 => 1], 'close_note' => 'Gave change',
        ])->assertSessionHas('success');
        $this->assertSame(-1000.0, (float) $session->fresh()->difference);
    }

    public function test_only_one_open_drawer_and_others_money_is_not_counted(): void
    {
        $this->open();
        $this->open()->assertSessionHas('error');

        // the admin's payment is not in the cashier's drawer
        DB::table('payments')->insert([
            'branch_id' => $this->inst['b1'], 'student_id' => DB::table('students')->value('id'), 'student_class_enrollment_id' => $this->inst['e1'],
            'user_id' => $this->inst['admin']->id, 'amount' => 9999, 'paid_at' => now(), 'payment_month' => '2026-12-01',
            'payment_method' => 'cash', 'status' => 'completed', 'receipt_number' => 'ADM1', 'payment_slot' => 799999,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $summary = app(\App\Services\Web\CashClosing\CashClosingService::class)->summary(CashSession::firstOrFail());
        $this->assertSame(1000.0, $summary['expected']);
    }

    public function test_admin_receives_and_can_reopen_and_cashier_cannot(): void
    {
        $this->open(500);
        $session = CashSession::firstOrFail();
        $this->actingAs($this->inst['cashier'])->post("/cash-closing/{$session->id}/close", ['counts' => [500 => 1]]);

        // cashier cannot see the list, receive or reopen
        $this->actingAs($this->inst['cashier'])->get('/cash-closing/sessions')->assertForbidden();
        $this->actingAs($this->inst['cashier'])->post("/cash-closing/sessions/{$session->id}/reopen")->assertForbidden();

        $this->actingAs($this->inst['admin'])->get('/cash-closing/sessions')->assertOk()->assertSee('Cashier');

        $this->actingAs($this->inst['admin'])->post("/cash-closing/sessions/{$session->id}/reopen")->assertSessionHas('success');
        $this->assertSame('open', $session->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['table_name' => 'cash_sessions', 'action' => 'reopened']);

        $this->actingAs($this->inst['cashier'])->post("/cash-closing/{$session->id}/close", ['counts' => [500 => 1]]);
        $this->actingAs($this->inst['admin'])->post("/cash-closing/sessions/{$session->id}/receive")->assertSessionHas('success');

        $session->refresh();
        $this->assertSame('received', $session->status);
        $this->assertSame($this->inst['admin']->id, (int) $session->received_by);
        $this->actingAs($this->inst['admin'])->post("/cash-closing/sessions/{$session->id}/reopen")->assertSessionHas('error');
    }

    public function test_a_change_after_closing_is_shown(): void
    {
        $this->open(0);
        $this->cashierPays(1000);
        $session = CashSession::firstOrFail();
        $this->actingAs($this->inst['cashier'])->post("/cash-closing/{$session->id}/close", ['counts' => [1000 => 1]]);

        // the payment is deleted later
        DB::table('payments')->where('receipt_number', 'CC1')->update(['deleted_at' => now()]);

        $this->actingAs($this->inst['admin'])->get("/cash-closing/sessions/{$session->id}")
            ->assertOk()->assertSee('changed after it was closed');
    }

    public function test_teacher_advances_come_out_of_the_drawer_salaries_do_not(): void
    {
        $this->open(5000);
        $i = $this->inst;
        DB::table('teacher_payments')->insert([
            ['branch_id' => $i['b1'], 'teacher_id' => $i['teacher'], 'user_id' => $i['cashier']->id, 'payment_type' => 'advance',
                'amount' => 1500, 'payment_date' => now()->toDateString(), 'status' => 'paid', 'created_at' => now(), 'updated_at' => now()],
            // a deduction is not cash
            ['branch_id' => $i['b1'], 'teacher_id' => $i['teacher'], 'user_id' => $i['cashier']->id, 'payment_type' => 'deduction',
                'amount' => 700, 'payment_date' => now()->toDateString(), 'status' => 'paid', 'created_at' => now(), 'updated_at' => now()],
        ]);
        // a salary paid in that time is not from the drawer
        DB::table('teacher_salaries')->insert([
            'branch_id' => $i['b1'], 'teacher_id' => $i['teacher'], 'user_id' => $i['cashier']->id,
            'salary_year' => 2026, 'salary_month' => 12, 'gross_amount' => 9000, 'net_amount' => 9000,
            'status' => 'paid', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $summary = app(\App\Services\Web\CashClosing\CashClosingService::class)->summary(CashSession::firstOrFail());

        $this->assertSame(1500.0, $summary['out']['teacher_advances']['amount']);
        $this->assertArrayNotHasKey('teacher_salaries', $summary['out']);
        $this->assertSame(3500.0, $summary['expected']);
    }
}
