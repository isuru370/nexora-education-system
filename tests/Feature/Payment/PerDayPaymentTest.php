<?php

namespace Tests\Feature\Payment;

use App\Support\PaymentRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Per class day payments: Maths 10 CMB paid by the day (Rs 250 a day).
 *
 * December 2026, today = Thu 10 Dec:
 *   Tue  1 Dec  attended          -> due
 *   Tue  8 Dec  not attended      -> absent (nothing to pay)
 *   Tue 15 Dec  cancelled         -> nothing to pay
 *   Tue 22 Dec, Tue 29 Dec        -> upcoming (can be paid in advance)
 */
class PerDayPaymentTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    /** @var array<string, int> date => schedule id */
    private array $days = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['status' => true])]);
        Carbon::setTestNow('2026-12-10 09:00:00');
        $this->buildInstitute();

        $rules = PaymentRules::all();
        $rules['per_day'] = true;
        PaymentRules::save($rules);

        DB::table('student_classes')->where('id', $this->inst['c1'])->update(['payment_type' => 'per_day']);
        DB::table('class_category_fee_options')->where('id', $this->inst['o1'])->update(['fee' => 250]);

        $pattern = DB::table('class_schedules')->where('id', $this->inst['schedule'])->value('class_schedule_pattern_id');
        foreach (['2026-12-01' => 'completed', '2026-12-08' => 'completed', '2026-12-15' => 'cancelled', '2026-12-22' => 'scheduled', '2026-12-29' => 'scheduled'] as $date => $status) {
            $this->days[$date] = DB::table('class_schedules')->insertGetId([
                'branch_id' => $this->inst['b1'], 'class_schedule_pattern_id' => $pattern, 'student_class_id' => $this->inst['c1'],
                'class_category_fee_id' => $this->inst['f1'], 'class_date' => $date, 'day_of_week' => 'tuesday',
                'start_time' => '15:00', 'end_time' => '17:00', 'status' => $status, 'is_active' => 1,
            ]);
        }
        DB::table('student_attendances')->insert([
            'branch_id' => $this->inst['b1'], 'student_id' => $this->inst['s1'], 'student_class_enrollment_id' => $this->inst['e1'],
            'class_schedule_id' => $this->days['2026-12-01'], 'attended_at' => '2026-12-01 15:05:00', 'mark_method' => 'qr_mobile',
        ]);

        Sanctum::actingAs($this->inst['cashier']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function info(): array
    {
        return $this->postJson('/api/new-payment/month-info', [
            'code' => 'S1', 'enrollment_id' => $this->inst['e1'], 'payment_month' => '2026-12',
        ])->assertOk()->json('data');
    }

    private function pay(array $dates, float $amount)
    {
        return $this->postJson('/api/new-payment/bulk-pay', ['payments' => [[
            'code' => 'S1', 'enrollment_id' => $this->inst['e1'], 'amount' => $amount, 'discount_amount' => 0,
            'payment_month' => '2026-12', 'payment_method' => 'cash', 'mark_method' => 'qr_mobile',
            'schedule_ids' => array_map(fn ($d) => $this->days[$d], $dates),
        ]]]);
    }

    public function test_the_month_lists_its_class_days_and_what_is_to_pay(): void
    {
        $info = $this->info();

        $this->assertSame('per_day', $info['payment_type']);
        $this->assertEquals(250, $info['per_day']['fee']);
        $this->assertSame(
            ['due', 'absent', 'cancelled', 'upcoming', 'upcoming'],
            array_column($info['per_day']['days'], 'status')
        );
        $this->assertSame(3, $info['per_day']['to_pay']);
        $this->assertEquals(750, $info['per_day']['payable']);
        $this->assertEquals(0, $info['hall_fee']);   // no hall fee per day
        $this->assertFalse($info['already_paid']);
    }

    public function test_days_are_paid_one_payment_each_and_the_month_is_paid_when_all_are(): void
    {
        // today's due day + one in advance, at once
        $this->pay(['2026-12-01', '2026-12-22'], 500)->assertSuccessful();

        $payments = DB::table('payments')->where('student_class_enrollment_id', $this->inst['e1'])
            ->where('payment_month', 'like', '2026-12%')->orderBy('payment_slot')->get();
        $this->assertCount(2, $payments);
        $this->assertSame([$this->days['2026-12-01'], $this->days['2026-12-22']], $payments->pluck('class_schedule_id')->map(fn ($id) => (int) $id)->all());
        $this->assertEquals([250, 250], $payments->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertStringContainsString('Class day', $payments[0]->note);

        // the teacher gets 60% of each day (no hall fee)
        $split = DB::table('payment_split_snapshots')->where('payment_id', $payments[0]->id)->first();
        $this->assertEquals(150, $split->teacher_amount);
        $this->assertEquals(0, $split->hall_fee);

        $info = $this->info();
        $this->assertSame(2, $info['per_day']['paid']);
        $this->assertFalse($info['already_paid']);

        // a day already paid, an absent day, a cancelled day: refused
        $this->pay(['2026-12-01'], 250)->assertStatus(409);
        $this->pay(['2026-12-08'], 250)->assertStatus(422);
        $this->pay(['2026-12-15'], 250)->assertStatus(422);
        $this->assertSame(2, DB::table('payments')->where('payment_month', 'like', '2026-12%')->where('student_class_enrollment_id', $this->inst['e1'])->count());

        // the last day: the month is paid
        $this->pay(['2026-12-29'], 250)->assertSuccessful();
        $this->assertTrue($this->info()['already_paid']);
    }

    public function test_a_monthly_class_is_unchanged_and_needs_no_day(): void
    {
        DB::table('student_classes')->where('id', $this->inst['c1'])->update(['payment_type' => 'monthly']);
        \App\Support\PerDayFee::forgetTypes();

        $this->postJson('/api/new-payment/bulk-pay', ['payments' => [[
            'code' => 'S1', 'enrollment_id' => $this->inst['e1'], 'amount' => 350, 'discount_amount' => 0,
            'payment_month' => '2026-12', 'payment_method' => 'cash', 'mark_method' => 'qr_mobile',
        ]]])->assertSuccessful();

        // a second payment for the month is still refused (already paid)
        $this->postJson('/api/new-payment/bulk-pay', ['payments' => [[
            'code' => 'S1', 'enrollment_id' => $this->inst['e1'], 'amount' => 350, 'discount_amount' => 0,
            'payment_month' => '2026-12', 'payment_method' => 'cash', 'mark_method' => 'qr_mobile',
        ]]])->assertStatus(409);

        $this->assertNull(DB::table('payments')->where('payment_month', 'like', '2026-12%')->value('class_schedule_id'));
    }

    public function test_the_rule_off_makes_every_class_monthly(): void
    {
        $rules = PaymentRules::all();
        $rules['per_day'] = false;
        PaymentRules::save($rules);

        $info = $this->info();
        $this->assertSame('monthly', $info['payment_type']);
        $this->assertNull($info['per_day']);
    }

    public function test_a_per_day_payment_needs_its_day(): void
    {
        $this->postJson('/api/new-payment/bulk-pay', ['payments' => [[
            'code' => 'S1', 'enrollment_id' => $this->inst['e1'], 'amount' => 250, 'discount_amount' => 0,
            'payment_month' => '2026-12', 'payment_method' => 'cash', 'mark_method' => 'qr_mobile',
        ]]])->assertStatus(422)->assertJsonFragment(['message' => 'Choose the class day(s) to pay.']);
    }

    public function test_the_offline_pack_has_the_days_and_an_offline_day_payment_syncs(): void
    {
        $pack = $this->getJson('/api/offline/pack')->assertOk()->json('data');
        $row = collect($pack['enrollments'])->firstWhere('id', $this->inst['e1']);
        $this->assertSame('per_day', $row['payment_type']);
        $this->assertSame(3, $row['per_day']['to_pay']);

        $this->postJson('/api/offline/sync', ['device_id' => 'phone-A3F2', 'items' => [[
            'local_uuid' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'payment', 'happened_at' => '2026-12-10T08:30:00+05:30',
            'student_id' => $this->inst['s1'], 'enrollment_id' => $this->inst['e1'], 'payment_month' => '2026-12',
            'amount' => 250, 'receipt_number' => 'OF-A3F2-0001', 'mark_method' => 'qr_mobile',
            'class_schedule_id' => $this->days['2026-12-01'],
        ]]])->assertOk()->assertJsonPath('results.0.status', 'synced');

        $this->assertSame($this->days['2026-12-01'], (int) DB::table('payments')->where('offline_receipt_number', 'OF-A3F2-0001')->value('class_schedule_id'));
    }
}
