<?php

namespace Tests\Feature\Staff;

use App\Models\PaymentSplitSnapshot;
use App\Models\TeacherPayment;
use App\Services\Web\TeacherSalary\TeacherSalaryCalculator;
use App\Support\SalaryDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Salary day (Teacher Salaries page, Admin): a month's fees paid until day D
 * of the next month count to that month's salary (App\Support\SalaryDay).
 */
class SalaryDayTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $receipt = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 10:00:00');
        SalaryDay::forget();
        $this->buildInstitute();
        DB::table('teacher_branches')->insert(['teacher_id' => $this->inst['teacher'], 'branch_id' => $this->inst['b1']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        SalaryDay::forget();
        parent::tearDown();
    }

    /** A class fee for $feeMonth paid at $paidAt (teacher gets 60% of 1000 = 600). */
    private function fee(string $paidAt, string $feeMonth): PaymentSplitSnapshot
    {
        $i = $this->inst;
        $payment = DB::table('payments')->insertGetId([
            'branch_id' => $i['b1'], 'student_id' => DB::table('students')->value('id'), 'student_class_enrollment_id' => $i['e1'],
            'user_id' => $i['admin']->id, 'amount' => 1000, 'paid_at' => $paidAt, 'payment_month' => $feeMonth,
            'payment_method' => 'cash', 'status' => 'completed', 'receipt_number' => 'SD' . (++$this->receipt),
            // a test-only slot so the same month can be paid more than once
            'payment_slot' => 900000 + $this->receipt,
        ]);

        return PaymentSplitSnapshot::create([
            'branch_id' => $i['b1'], 'payment_id' => $payment, 'class_fee' => 1000, 'hall_fee' => 0, 'total_fee' => 1000,
            'student_class_id' => $i['c1'], 'student_class_enrollment_id' => $i['e1'],
            'class_payment_config_id' => DB::table('class_payment_configs')->where('student_class_id', $i['c1'])->value('id'),
            'teacher_id' => $i['teacher'], 'payment_amount' => 1000, 'teacher_percentage' => 60, 'organizer_percentage' => 0,
            'institution_percentage' => 40, 'teacher_amount' => 600, 'organizer_amount' => 0, 'institution_amount' => 400,
            'payment_date' => $paidAt,
        ]);
    }

    private function gross(int $year, int $month): float
    {
        return (float) app(TeacherSalaryCalculator::class)
            ->grossByTeacher($this->inst['b1'], $year, $month)->get($this->inst['teacher'], 0);
    }

    private function saveDay(int $day, ?string $from = null)
    {
        return $this->actingAs($this->inst['admin'])->post('/teacher-salaries/salary-day', array_filter([
            'salary_day' => $day, 'salary_day_from' => $from,
        ], fn ($v) => $v !== null));
    }

    public function test_off_by_default_fees_go_to_the_month_they_were_paid(): void
    {
        $this->assertFalse(SalaryDay::rule()['enabled']);
        $fee = $this->fee('2027-01-05 09:00:00', '2026-12-01');

        $this->assertSame('2027-01-01', $fee->salary_month->toDateString());
    }

    public function test_the_users_examples_with_salary_day_10(): void
    {
        $this->saveDay(10, '2026-12')->assertSessionHas('success');

        $this->assertSame('2026-12-01', $this->fee('2026-12-28 09:00:00', '2026-12-01')->salary_month->toDateString());
        $this->assertSame('2026-12-01', $this->fee('2027-01-02 09:00:00', '2026-12-01')->salary_month->toDateString());
        $this->assertSame('2026-12-01', $this->fee('2027-01-08 09:00:00', '2026-12-01')->salary_month->toDateString());
        $this->assertSame('2027-01-01', $this->fee('2027-01-12 09:00:00', '2026-12-01')->salary_month->toDateString());
        // a January fee paid early in December -> January salary
        $this->assertSame('2027-01-01', $this->fee('2026-12-20 09:00:00', '2027-01-01')->salary_month->toDateString());

        $this->assertSame(1800.0, $this->gross(2026, 12));
        $this->assertSame(1200.0, $this->gross(2027, 1));
    }

    public function test_saving_moves_unpaid_months_fees_and_keeps_months_before_it(): void
    {
        $before = $this->fee('2026-12-03 09:00:00', '2026-11-01');   // early Dec, Nov fee
        $dec = $this->fee('2026-12-15 09:00:00', '2027-01-01');      // Jan fee paid in Dec

        $this->saveDay(10, '2026-12')->assertSessionHas('success');

        // Dec 3 would be "November" but the rule starts from December
        $this->assertSame('2026-12-01', $before->fresh()->salary_month->toDateString());
        $this->assertSame('2027-01-01', $dec->fresh()->salary_month->toDateString());
        $this->assertDatabaseHas('activity_logs', ['action' => 'salary_day_updated']);
    }

    public function test_cannot_start_from_a_month_with_a_paid_salary(): void
    {
        DB::table('teacher_salaries')->insert([
            'branch_id' => $this->inst['b1'], 'teacher_id' => $this->inst['teacher'], 'user_id' => $this->inst['admin']->id,
            'salary_year' => 2026, 'salary_month' => 12, 'gross_amount' => 0, 'net_amount' => 0,
            'status' => 'paid', 'paid_at' => '2026-12-29 10:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->saveDay(10, '2026-12')->assertSessionHas('error');
        $this->assertFalse(SalaryDay::rule()['enabled']);

        $this->saveDay(10, '2027-01')->assertSessionHas('success');
        $this->assertSame('2027-01', SalaryDay::rule()['from']);
    }

    public function test_only_admin_can_change_it(): void
    {
        $branchAdmin = $this->makeRoleUser('BRANCH_ADMIN', $this->inst['b1']);

        $this->actingAs($branchAdmin)->post('/teacher-salaries/salary-day', ['salary_day' => 10])->assertForbidden();
        $this->assertFalse(SalaryDay::rule()['enabled']);
    }

    public function test_advance_before_salary_day_goes_to_last_month_only_while_it_is_unpaid(): void
    {
        $this->saveDay(10, '2026-12');
        $this->fee('2026-12-10 09:00:00', '2026-12-01');
        Carbon::setTestNow('2027-01-05 10:00:00');

        $this->actingAs($this->inst['admin'])->post('/teacher-salaries/' . $this->inst['teacher'] . '/payment', [
            'branch_id' => $this->inst['b1'], 'payment_type' => 'advance', 'amount' => 100, 'payment_date' => '2027-01-05',
        ])->assertSessionHas('success');

        $this->assertSame('2026-12-01', TeacherPayment::query()->latest('id')->first()->salary_month->toDateString());

        // pay December, then the next advance (still before the 10th) goes to January
        $this->actingAs($this->inst['admin'])->post('/teacher-salaries/' . $this->inst['teacher'] . '/pay', [
            'branch_id' => $this->inst['b1'], 'year' => 2026, 'month' => 12,
        ])->assertSessionHas('success');
        $this->assertSame(500.0, (float) DB::table('teacher_salaries')->where('salary_month', 12)->value('net_amount'));

        Carbon::setTestNow('2027-01-06 10:00:00');
        $this->fee('2027-01-06 09:00:00', '2027-01-01');
        $this->actingAs($this->inst['admin'])->post('/teacher-salaries/' . $this->inst['teacher'] . '/payment', [
            'branch_id' => $this->inst['b1'], 'payment_type' => 'advance', 'amount' => 50, 'payment_date' => '2027-01-06',
        ])->assertSessionHas('success');

        $this->assertSame('2027-01-01', TeacherPayment::query()->latest('id')->first()->salary_month->toDateString());
    }

    public function test_fee_paid_after_an_early_salary_goes_into_the_next_salary(): void
    {
        $this->saveDay(10, '2026-12');
        $this->fee('2026-12-10 09:00:00', '2026-12-01');
        Carbon::setTestNow('2027-01-05 10:00:00');

        // paying before the salary day shows a note, and is allowed
        $this->actingAs($this->inst['admin'])
            ->get('/teacher-salaries/' . $this->inst['teacher'] . '/2026/12?branch_id=' . $this->inst['b1'])
            ->assertOk()->assertSee('10 Jan 2027');

        $this->actingAs($this->inst['admin'])->post('/teacher-salaries/' . $this->inst['teacher'] . '/pay', [
            'branch_id' => $this->inst['b1'], 'year' => 2026, 'month' => 12,
        ])->assertSessionHas('success');

        Carbon::setTestNow('2027-01-08 10:00:00');
        $late = $this->fee('2027-01-08 09:00:00', '2026-12-01');
        $this->assertSame('2026-12-01', $late->salary_month->toDateString());

        $totals = app(TeacherSalaryCalculator::class)->forTeacher($this->inst['teacher'], $this->inst['b1'], 2027, 1);
        $this->assertSame(600.0, $totals['carried']);
        $this->assertSame(['2026-12' => 600.0], $totals['carried_months']);
    }

    public function test_salary_page_opens_on_last_month_until_the_salary_day(): void
    {
        $this->saveDay(10, '2026-12');
        Carbon::setTestNow('2027-01-07 10:00:00');

        $this->actingAs($this->inst['admin'])->get('/teacher-salaries?branch_id=' . $this->inst['b1'])
            ->assertOk()->assertSee('December 2026');

        Carbon::setTestNow('2027-01-11 10:00:00');
        $this->actingAs($this->inst['admin'])->get('/teacher-salaries?branch_id=' . $this->inst['b1'])
            ->assertOk()->assertSee('January 2027');
    }

    public function test_annual_report_counts_a_salary_in_its_salary_month(): void
    {
        $query = app(\App\Services\Web\Report\PaymentReportQuery::class);
        DB::table('teacher_salaries')->insert([
            'branch_id' => $this->inst['b1'], 'teacher_id' => $this->inst['teacher'], 'user_id' => $this->inst['admin']->id,
            'salary_year' => 2026, 'salary_month' => 11, 'gross_amount' => 700, 'net_amount' => 700,
            'status' => 'paid', 'paid_at' => '2026-12-08 10:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $filter = new \App\Services\Web\Report\ReportFilter(
            Carbon::parse('2026-11-01')->startOfDay(), Carbon::parse('2026-11-30')->endOfDay(), collect([$this->inst['b1']])
        );

        $this->assertSame(700.0, (float) $query->teacherSalariesBySalaryMonth($filter)->sum('net_amount'));
        $this->assertSame(0.0, (float) $query->teacherSalaries($filter)->sum('net_amount'));
    }
}
