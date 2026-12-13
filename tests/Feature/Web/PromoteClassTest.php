<?php

namespace Tests\Feature\Web;

use App\Models\ClassPromotion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * "Promote Class": "Maths 10 CMB" (grade 10) goes on as "Maths 11 CMB"
 * (grade 11) from a start date; the old class stays as it was.
 */
class PromoteClassTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $grade11;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-01 10:00:00');
        $this->buildInstitute();
        $this->grade11 = DB::table('grades')->insertGetId(['grade_name' => '11']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function promote(string $start, array $students, array $schedules = null)
    {
        $i = $this->inst;

        return $this->actingAs($i['admin'])->post('/class-promotions', [
            'from_class_id' => $i['c1'],
            'class_name' => 'Maths 11 CMB',
            'grade_id' => $this->grade11,
            'teacher_id' => $i['teacher'],
            'start_date' => $start,
            'schedule_until' => Carbon::parse($start)->addYear()->subDay()->toDateString(),
            'student_ids' => $students,
            'schedules' => $schedules ?? [
                ['include' => 1, 'class_day' => 'sunday', 'start_time' => '08:00', 'end_time' => '10:00', 'class_category_fee_id' => $i['f1']],
                ['include' => 1, 'class_day' => 'wednesday', 'start_time' => '15:00', 'end_time' => '17:00', 'class_category_fee_id' => $i['f1']],
                ['class_day' => 'friday', 'start_time' => '15:00', 'end_time' => '17:00', 'class_category_fee_id' => $i['f1']], // not ticked
            ],
        ]);
    }

    private function newClassId(): int
    {
        return (int) ClassPromotion::value('to_class_id');
    }

    public function test_admin_and_branch_admin_only(): void
    {
        $this->actingAs($this->inst['cashier'])->get('/class-promotions')->assertForbidden();
        $this->actingAs($this->inst['admin'])->get('/class-promotions')->assertOk()->assertSee('Maths 10 CMB');
    }

    public function test_a_branch_admin_promotes_the_classes_of_their_own_branch(): void
    {
        $i = $this->inst;
        $branchAdmin = $this->makeRoleUser('BRANCH_ADMIN', $i['b1']);

        // only their branch's classes
        $this->actingAs($branchAdmin)->get('/class-promotions')->assertOk()
            ->assertSee('Maths 10 CMB')->assertDontSee('Maths 10 KDY');
        $this->actingAs($branchAdmin)->get('/class-promotions/create?class_id=' . $i['c2'])
            ->assertRedirect('/class-promotions');

        // from today: the new timetable from 5 Dec, the old days before stay
        $this->actingAs($branchAdmin)->post('/class-promotions', [
            'from_class_id' => $i['c1'], 'class_name' => 'Maths 11 CMB', 'grade_id' => $this->grade11,
            'teacher_id' => $i['teacher'], 'start_date' => '2026-10-01', 'schedule_until' => '2027-09-30',
            'student_ids' => [$i['s1']],
            'schedules' => [['include' => 1, 'class_day' => 'sunday', 'start_time' => '08:00', 'end_time' => '10:00', 'class_category_fee_id' => $i['f1']]],
        ])->assertRedirect();
        $promotion = ClassPromotion::firstOrFail();
        $this->actingAs($branchAdmin)->get('/class-promotions/' . $promotion->id)->assertOk();

        // a class of another branch
        $this->actingAs($branchAdmin)->post('/class-promotions', [
            'from_class_id' => $i['c2'], 'class_name' => 'Maths 11 KDY', 'grade_id' => $this->grade11,
            'teacher_id' => $i['teacher'], 'start_date' => '2026-10-01', 'schedule_until' => '2027-09-30',
            'student_ids' => [$i['s3']],
        ])->assertSessionHas('error', 'Class not found.');
        $this->assertSame(1, ClassPromotion::count());

        // not their branch: no history, no page, no undo
        DB::table('branch_users')->where('user_id', $branchAdmin->id)->update(['branch_id' => $i['b2']]);
        $this->actingAs($branchAdmin->fresh())->get('/class-promotions')->assertOk()->assertDontSee('Maths 11 CMB');
        $this->actingAs($branchAdmin->fresh())->get('/class-promotions/' . $promotion->id)->assertForbidden();
        $this->actingAs($branchAdmin->fresh())->post('/class-promotions/' . $promotion->id . '/undo')->assertForbidden();
    }

    public function test_form_suggests_next_grade_copies_schedule_and_warns_about_paid_months(): void
    {
        $this->actingAs($this->inst['admin'])
            ->get('/class-promotions/create?class_id=' . $this->inst['c1'] . '&start_date=2026-10-01')
            ->assertOk()
            ->assertSee('value="Maths 11 CMB"', false)
            ->assertSee('A. Silva')
            ->assertSee('B. Perera')
            ->assertSee('Oct 2026')                                  // S1 paid October to the old class
            ->assertSee('already paid the old class')
            ->assertSee('<option value="tuesday" selected>', false); // old schedule: Tuesday
    }

    public function test_promote_from_next_year_then_the_start_date_closes_the_old_class(): void
    {
        $i = $this->inst;

        $this->promote('2027-01-01', [$i['s1']])->assertRedirect();

        $p = ClassPromotion::first();
        $this->assertSame(ClassPromotion::SCHEDULED, $p->status);
        $new = $this->newClassId();

        // new class: grade 11, same subject / branch; fee, option and teacher % copied
        $class = DB::table('student_classes')->find($new);
        $this->assertSame('Maths 11 CMB', $class->class_name);
        $this->assertSame($this->grade11, (int) $class->grade_id);
        $this->assertSame($i['b1'], (int) $class->branch_id);
        $option = DB::table('class_category_fee_options as o')
            ->join('class_category_fees as f', 'f.id', '=', 'o.class_category_fee_id')
            ->where('f.student_class_id', $new)->first(['o.id', 'o.fee', 'f.id as fee_id']);
        $this->assertEquals(2000, $option->fee);
        $this->assertSame(1, DB::table('class_payment_configs')->where('student_class_id', $new)->where('teacher_percentage', 60)->count());

        // only S1 moved, from the start date, same fee option
        $enrollment = DB::table('student_class_enrollments')->where('student_class_id', $new)->get();
        $this->assertCount(1, $enrollment);
        $this->assertSame($i['s1'], (int) $enrollment[0]->student_id);
        $this->assertSame('2027-01-01', substr($enrollment[0]->enrolled_at, 0, 10));
        $this->assertSame($option->id, (int) $enrollment[0]->class_category_fee_option_id);

        // schedule: Sunday + Wednesday in 2027 (Friday not ticked)
        $this->assertSame(2, DB::table('class_schedule_patterns')->where('student_class_id', $new)->count());
        $this->assertSame(52 + 52, DB::table('class_schedules')->where('student_class_id', $new)->count());
        $this->assertSame(0, DB::table('class_schedules')->where('student_class_id', $new)->where('class_date', '<', '2027-01-01')->count());

        // old class: goes on until 2026-12-31
        $this->assertTrue((bool) DB::table('student_classes')->where('id', $i['c1'])->value('is_active'));
        $e1 = DB::table('student_class_enrollments')->find($i['e1']);
        $this->assertTrue((bool) $e1->is_active);
        $this->assertSame('2026-12-31', substr($e1->left_at, 0, 10));
        $this->assertSame('scheduled', DB::table('class_schedules')->where('id', $i['schedule'])->value('status'));
        $grade10 = (int) DB::table('grades')->where('grade_name', '10')->value('id');
        $this->assertSame($grade10, (int) DB::table('students')->where('id', $i['s1'])->value('grade_id'));

        // ---- the start date comes
        Carbon::setTestNow('2027-01-01 00:30:00');
        $this->artisan('nexora:apply-class-promotions')->expectsOutput('Finished 1 class promotion(s).')->assertExitCode(0);

        $this->assertSame(ClassPromotion::DONE, $p->fresh()->status);
        $this->assertFalse((bool) DB::table('student_classes')->where('id', $i['c1'])->value('is_active'));
        $this->assertFalse((bool) DB::table('student_classes')->where('id', $i['c1'])->value('is_ongoing'));
        $this->assertFalse((bool) DB::table('student_class_enrollments')->where('id', $i['e1'])->value('is_active'));
        $this->assertFalse((bool) DB::table('student_class_enrollments')->where('id', $i['e2'])->value('is_active'));
        $this->assertSame($this->grade11, (int) DB::table('students')->where('id', $i['s1'])->value('grade_id'));
        $this->assertSame($grade10, (int) DB::table('students')->where('id', $i['s2'])->value('grade_id')); // left, not moved

        // the old class name / grade did not change (old reports stay right)
        $this->assertSame('Maths 10 CMB', DB::table('student_classes')->where('id', $i['c1'])->value('class_name'));
        $this->assertSame($grade10, (int) DB::table('student_classes')->where('id', $i['c1'])->value('grade_id'));

        $this->actingAs($i['admin'])->get('/class-promotions/' . $p->id)
            ->assertOk()->assertSee('Maths 10 CMB → Maths 11 CMB', false)->assertSee('B. Perera')->assertSee('Done');
    }

    public function test_promote_from_today_closes_old_class_now_and_cancels_its_sessions(): void
    {
        $i = $this->inst;

        // S2's grade was not up to date (still 9 in a grade 10 class): gets 11 too
        $grade9 = DB::table('grades')->insertGetId(['grade_name' => '9']);
        DB::table('students')->where('id', $i['s2'])->update(['grade_id' => $grade9]);

        $this->promote('2026-10-01', [$i['s1'], $i['s2']]);

        $this->assertSame(ClassPromotion::DONE, ClassPromotion::value('status'));
        $this->assertFalse((bool) DB::table('student_classes')->where('id', $i['c1'])->value('is_active'));
        // not "ongoing" either: off the Class Schedule, today's classes and the apps
        $this->assertFalse((bool) DB::table('student_classes')->where('id', $i['c1'])->value('is_ongoing'));
        $this->assertSame('cancelled', DB::table('class_schedules')->where('id', $i['schedule'])->value('status'));
        $this->assertSame('2026-09-30', substr(DB::table('class_schedule_patterns')->where('student_class_id', $i['c1'])->value('end_date'), 0, 10));
        $this->assertSame(2, DB::table('students')->where('grade_id', $this->grade11)->count());
    }

    public function test_undo_puts_everything_back_unless_the_new_class_has_payments(): void
    {
        $i = $this->inst;

        DB::table('student_classes')->where('id', $i['c1'])->update(['is_ongoing' => true]);

        $this->promote('2026-10-01', [$i['s1'], $i['s2']]);
        $p = ClassPromotion::first();
        $this->assertFalse((bool) DB::table('student_classes')->where('id', $i['c1'])->value('is_ongoing'));
        $new = $this->newClassId();

        // a payment on the new class blocks undo
        $enrollment = DB::table('student_class_enrollments')->where('student_class_id', $new)->value('id');
        $payment = DB::table('payments')->insertGetId([
            'branch_id' => $i['b1'], 'student_id' => $i['s1'], 'student_class_enrollment_id' => $enrollment,
            'user_id' => $i['cashier']->id, 'amount' => 2000, 'paid_at' => now(), 'payment_month' => '2026-10-01',
            'payment_method' => 'cash', 'status' => 'completed', 'receipt_number' => 'R-NEW',
        ]);
        $this->actingAs($i['admin'])->post("/class-promotions/{$p->id}/undo")
            ->assertSessionHas('error', 'The new class already has payments: it cannot be undone.');

        DB::table('payments')->where('id', $payment)->delete();

        $this->actingAs($i['admin'])->post("/class-promotions/{$p->id}/undo")->assertRedirect("/class-promotions/{$p->id}");

        $this->assertSame(ClassPromotion::UNDONE, $p->fresh()->status);
        $this->assertNotNull(DB::table('student_classes')->where('id', $new)->value('deleted_at'));
        $this->assertTrue((bool) DB::table('student_classes')->where('id', $i['c1'])->value('is_active'));
        $this->assertTrue((bool) DB::table('student_classes')->where('id', $i['c1'])->value('is_ongoing'));
        $e1 = DB::table('student_class_enrollments')->find($i['e1']);
        $this->assertTrue((bool) $e1->is_active);
        $this->assertNull($e1->left_at);
        $this->assertSame('scheduled', DB::table('class_schedules')->where('id', $i['schedule'])->value('status'));
        $this->assertSame('2026-12-31', substr(DB::table('class_schedule_patterns')->where('student_class_id', $i['c1'])->value('end_date'), 0, 10));
        $this->assertSame(0, DB::table('students')->where('grade_id', $this->grade11)->count());

        // the old class can be promoted again
        $this->promote('2026-10-01', [$i['s1']])->assertSessionHasNoErrors();
        $this->assertSame(2, ClassPromotion::count());
    }

    private function paymentRows()
    {
        $json = $this->postJson('/new-payment/read', ['code' => 'S1'])->assertOk()->json();

        return collect(data_get($json, 'data.classes') ?? data_get($json, 'classes') ?? []);
    }

    public function test_old_class_months_before_the_promotion_can_still_be_paid(): void
    {
        $i = $this->inst;
        Carbon::setTestNow('2026-12-05 10:00:00');
        DB::table('payments')->where('student_class_enrollment_id', $i['e1'])->delete();

        $this->promote('2026-12-05', [$i['s1']]);
        $this->assertFalse((bool) DB::table('student_class_enrollments')->where('id', $i['e1'])->value('is_active'));
        $newEnrollment = (int) DB::table('student_class_enrollments')->where('student_class_id', $this->newClassId())
            ->where('student_id', $i['s1'])->value('id');

        $this->actingAs($i['cashier']);

        // S1 came to the old class in Oct 2026 and did not pay: only the old
        // class is shown (one row per promoted class), with Oct to pay
        $rows = $this->paymentRows();
        $old = $rows->firstWhere('enrollment_id', $i['e1']);
        $this->assertTrue($old['previous_class']);
        $this->assertSame('2026-12', $old['pay_before_month']);
        $this->assertSame([['month' => '2026-10', 'name' => 'Oct 2026']], $old['previous_due_months']);
        $this->assertNull($rows->firstWhere('enrollment_id', $newEnrollment));

        $pay = fn (string $month) => $this->postJson('/new-payment/pay', [
            'code' => 'S1', 'enrollment_id' => $i['e1'], 'amount' => 2000, 'discount_amount' => 0,
            'payment_month' => $month, 'payment_method' => 'cash', 'mark_method' => 'manual_web',
        ]);

        // any old month (no limit); December and later go to the new class
        $pay('2026-03')->assertSuccessful();
        $this->assertGreaterThanOrEqual(400, $pay('2026-12')->status());
        $this->assertGreaterThanOrEqual(400, $pay('2027-01')->status());

        // March paid: Oct still to pay, still the old class only
        $this->assertNull($this->paymentRows()->firstWhere('enrollment_id', $newEnrollment));

        // Oct paid: nothing left -> the new class is shown, not the old one
        $pay('2026-10')->assertSuccessful();
        $rows = $this->paymentRows();
        $this->assertNull($rows->firstWhere('enrollment_id', $i['e1']));
        $new = $rows->firstWhere('enrollment_id', $newEnrollment);
        $this->assertFalse($new['previous_class']);

        // nothing paid in the new class yet: its last payment is the old class's
        $this->assertSame('2026-10-01', $new['last_payment']['payment_month']);
        $this->assertSame('Maths 10 CMB', $new['last_payment']['previous_class']);

        // an enrollment simply made inactive (class not promoted) stays closed
        DB::table('student_class_enrollments')->where('id', $i['e3'])->update(['is_active' => false]);
        $this->assertNull(\App\Support\PromotedEnrollments::payableBefore(\App\Models\StudentClassEnrollment::findOrFail($i['e3'])));
    }

    public function test_a_month_with_no_attendance_is_not_to_pay(): void
    {
        $i = $this->inst;
        Carbon::setTestNow('2026-12-05 10:00:00');
        DB::table('payments')->where('student_class_enrollment_id', $i['e1'])->delete();
        DB::table('student_attendances')->where('student_class_enrollment_id', $i['e1'])->delete();

        $this->promote('2026-12-05', [$i['s1']]);
        $this->actingAs($i['cashier']);

        // no class attended in the old class: nothing to pay, the new class only
        $rows = $this->paymentRows();
        $this->assertNull($rows->firstWhere('enrollment_id', $i['e1']));
        $this->assertNotNull($rows->firstWhere('student_class_id', $this->newClassId()) ?? $rows->firstWhere('class_id', $this->newClassId()));
    }

    public function test_skip_the_old_class_months_then_undo(): void
    {
        $i = $this->inst;
        Carbon::setTestNow('2026-12-05 10:00:00');
        DB::table('payments')->where('student_class_enrollment_id', $i['e1'])->delete();
        $this->promote('2026-12-05', [$i['s1']]);
        $newEnrollment = (int) DB::table('student_class_enrollments')->where('student_class_id', $this->newClassId())
            ->where('student_id', $i['s1'])->value('id');

        $this->actingAs($i['cashier']);

        // not an old place
        $this->postJson(route('new-payment.previous-class.skip', $newEnrollment))->assertStatus(422);

        $this->postJson(route('new-payment.previous-class.skip', $i['e1']))->assertOk()->assertJson(['status' => 'success']);
        $skip = \App\Models\PromotedClassSkip::firstOrFail();
        $this->assertSame(['2026-10'], $skip->months);
        $this->assertSame($i['cashier']->id, $skip->user_id);

        // the new class is shown, with the skip (for Undo)
        $rows = $this->paymentRows();
        $this->assertNull($rows->firstWhere('enrollment_id', $i['e1']));
        $new = $rows->firstWhere('enrollment_id', $newEnrollment);
        $this->assertSame(['Oct 2026'], $new['previous_skip']['months']);
        $this->assertSame('Maths 10 CMB', $new['previous_skip']['class_name']);
        $this->assertSame(0, DB::table('payments')->where('student_class_enrollment_id', $i['e1'])->count());

        // Undo: the old class is back with Oct to pay
        $this->deleteJson(route('new-payment.previous-class.undo', $skip->id))->assertOk();
        $this->assertSame(0, \App\Models\PromotedClassSkip::count());
        $this->assertNotNull($this->paymentRows()->firstWhere('enrollment_id', $i['e1']));

        // the staff app can skip too
        \Laravel\Sanctum\Sanctum::actingAs($i['cashier']);
        $this->postJson('/api/new-payment/previous-class/' . $i['e1'] . '/skip')->assertOk()->assertJson(['success' => true]);
        $this->assertSame(1, \App\Models\PromotedClassSkip::count());
    }

    public function test_no_student_ticked_is_refused(): void
    {
        $this->promote('2027-01-01', [])->assertSessionHasErrors('student_ids');
        $this->assertSame(0, ClassPromotion::count());
    }
}
