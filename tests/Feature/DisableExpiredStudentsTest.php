<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * disable:expired-students (every night): no attendance for 2 months ->
 * student disabled and out of the classes. Students imported from an old
 * system (old enrolled_at, no attendance imported) must not be disabled
 * the first night.
 */
class DisableExpiredStudentsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    /** Attendance marked in this system since $date (the branch is "ready"). */
    private function systemUsedSince(string $date): void
    {
        foreach ([$this->inst['b1'], $this->inst['b2']] as $i => $branch) {
            $this->attendanceOn($date, $branch, $i);
        }
    }

    private function attendanceOn(string $date, int $branch, int $n): void
    {
        $schedule = (array) DB::table('class_schedules')->first();
        unset($schedule['id']);
        $scheduleId = DB::table('class_schedules')->insertGetId(['class_date' => date('Y-m-d', strtotime($date . " +{$n} day")), 'branch_id' => $branch, 'status' => 'completed'] + $schedule);

        $row = (array) DB::table('student_attendances')->first();
        unset($row['id']);
        if (array_key_exists('local_uuid', $row)) {
            $row['local_uuid'] = null;
        }
        DB::table('student_attendances')->insert(['attended_at' => $date . ' 15:05:00', 'class_schedule_id' => $scheduleId, 'branch_id' => $branch] + $row);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_imported_enrollments_are_counted_from_the_import_day(): void
    {
        Carbon::setTestNow('2026-11-04 00:00:00');
        $this->buildInstitute();
        $this->systemUsedSince('2026-06-01');

        // S2: enrolled in 2026-01 (old system), row made here yesterday (import)
        DB::table('student_class_enrollments')->where('id', $this->inst['e2'])
            ->update(['created_at' => '2026-11-03 23:10:00']);
        // S3: same, but the row is old in this system too and has no attendance
        DB::table('student_class_enrollments')->where('id', $this->inst['e3'])
            ->update(['created_at' => '2026-05-01 10:00:00']);

        $this->artisan('disable:expired-students')->assertExitCode(0);

        $this->assertSame(1, (int) DB::table('students')->where('id', $this->inst['s2'])->value('is_active'));
        $this->assertSame(1, (int) DB::table('student_class_enrollments')->where('id', $this->inst['e2'])->value('is_active'));

        $this->assertSame(0, (int) DB::table('students')->where('id', $this->inst['s3'])->value('is_active'));
        $this->assertSame(0, (int) DB::table('student_class_enrollments')->where('id', $this->inst['e3'])->value('is_active'));

        // S1 attended on 2026-10-06: stays
        $this->assertSame(1, (int) DB::table('students')->where('id', $this->inst['s1'])->value('is_active'));
    }

    public function test_a_reactivated_student_gets_two_months_before_the_next_disable(): void
    {
        Carbon::setTestNow('2026-11-04 00:00:00');
        $this->buildInstitute();
        $this->systemUsedSince('2026-06-01');
        DB::table('student_class_enrollments')->where('id', $this->inst['e3'])
            ->update(['created_at' => '2026-05-01 10:00:00']);

        // night 1: S3 disabled
        $this->artisan('disable:expired-students')->assertExitCode(0);
        $this->assertSame(0, (int) DB::table('students')->where('id', $this->inst['s3'])->value('is_active'));

        // the admin re-activates S3 the next morning
        Carbon::setTestNow('2026-11-04 09:00:00');
        $this->artisan('nexora:reactivate-auto-disabled', ['--date' => '2026-11-04'])->assertExitCode(0);
        $this->assertSame(1, (int) DB::table('students')->where('id', $this->inst['s3'])->value('is_active'));

        // night 2 (and later in the 2 months): S3 stays, still no attendance
        Carbon::setTestNow('2026-11-05 00:00:00');
        $this->artisan('disable:expired-students')->assertExitCode(0);
        $this->assertSame(1, (int) DB::table('students')->where('id', $this->inst['s3'])->value('is_active'));
        $this->assertSame(1, (int) DB::table('student_class_enrollments')->where('id', $this->inst['e3'])->value('is_active'));

        // 2 months after the re-activation, still no attendance: disabled again
        Carbon::setTestNow('2027-01-05 00:00:00');
        $this->artisan('disable:expired-students')->assertExitCode(0);
        $this->assertSame(0, (int) DB::table('students')->where('id', $this->inst['s3'])->value('is_active'));
    }

    public function test_the_admin_can_turn_it_off_or_choose_the_months(): void
    {
        Carbon::setTestNow('2026-11-04 00:00:00');
        $this->buildInstitute();
        $this->systemUsedSince('2026-06-01');
        DB::table('student_class_enrollments')->where('id', $this->inst['e3'])
            ->update(['created_at' => '2026-05-01 10:00:00']);

        // a cashier cannot change it
        $this->actingAs($this->inst['cashier'])->post(route('auto-disabled-students.settings'), ['on' => 0, 'months' => 2])->assertForbidden();

        // OFF: nobody disabled
        $this->actingAs($this->inst['admin'])->post(route('auto-disabled-students.settings'), ['on' => 0, 'months' => 2])
            ->assertSessionHas('success');
        $this->assertFalse(\App\Support\StudentAutoDisableRule::enabled());
        $this->artisan('disable:expired-students')->expectsOutputToContain('off')->assertExitCode(0);
        $this->assertSame(1, (int) DB::table('students')->where('id', $this->inst['s3'])->value('is_active'));
        $this->actingAs($this->inst['admin'])->get(route('auto-disabled-students.index'))->assertSee('Auto-disable is OFF');

        // ON, 6 months: S3 (no attendance since before 2026-06) is not 6 months old here yet
        $this->actingAs($this->inst['admin'])->post(route('auto-disabled-students.settings'), ['on' => 1, 'months' => 6]);
        $this->assertSame(6, \App\Support\StudentAutoDisableRule::months());
        $this->artisan('disable:expired-students')->assertExitCode(0);
        $this->assertSame(1, (int) DB::table('students')->where('id', $this->inst['s3'])->value('is_active'));

        // ON, 2 months (the default): disabled
        $this->actingAs($this->inst['admin'])->post(route('auto-disabled-students.settings'), ['on' => 1, 'months' => 2]);
        $this->artisan('disable:expired-students')->assertExitCode(0);
        $this->assertSame(0, (int) DB::table('students')->where('id', $this->inst['s3'])->value('is_active'));

        $this->actingAs($this->inst['admin'])->post(route('auto-disabled-students.settings'), ['on' => 1, 'months' => 9])
            ->assertSessionHasErrors('months');
    }

    public function test_after_two_months_without_attendance_an_imported_student_is_disabled(): void
    {
        Carbon::setTestNow('2027-01-05 00:00:00');
        $this->buildInstitute();
        $this->systemUsedSince('2026-06-01');
        DB::table('student_class_enrollments')->where('id', $this->inst['e2'])
            ->update(['created_at' => '2026-11-03 23:10:00']);

        $this->artisan('disable:expired-students')->assertExitCode(0);

        $this->assertSame(0, (int) DB::table('students')->where('id', $this->inst['s2'])->value('is_active'));
    }

    private function runOldEnrollmentWithoutAttendance(): void
    {
        Carbon::setTestNow('2026-11-04 00:00:00');
        $this->buildInstitute();
        $this->systemUsedSince('2026-06-01');
        DB::table('student_class_enrollments')->where('id', $this->inst['e2'])
            ->update(['created_at' => '2026-05-01 10:00:00']);
        $this->artisan('disable:expired-students')->assertExitCode(0);
    }

    public function test_nobody_is_disabled_before_the_branch_has_two_months_of_attendance(): void
    {
        // Success Academy: students, classes and enrollments imported with
        // their OLD dates, first attendance here on 2026-10-06
        Carbon::setTestNow('2026-11-05 00:00:00');
        $this->buildInstitute();
        DB::table('student_class_enrollments')->update(['created_at' => '2026-01-01 10:00:00']);

        $this->artisan('disable:expired-students')
            ->expectsOutput('No branch has 2 months of attendance in this system yet. Nobody was disabled.')
            ->assertExitCode(0);

        $this->assertSame(0, DB::table('students')->where('is_active', 0)->count());
        $this->assertSame(0, DB::table('student_auto_disables')->count());
    }

    public function test_command_reactivates_everyone_disabled_on_the_last_run(): void
    {
        $this->runOldEnrollmentWithoutAttendance();
        $this->assertSame(0, (int) DB::table('students')->where('id', $this->inst['s2'])->value('is_active'));

        $this->artisan('nexora:reactivate-auto-disabled', ['--dry-run' => true])->assertExitCode(0);
        $this->assertSame(0, (int) DB::table('students')->where('id', $this->inst['s2'])->value('is_active'));

        $disabled = DB::table('student_auto_disables')->count();
        $this->artisan('nexora:reactivate-auto-disabled')
            ->expectsOutput("Re-activated {$disabled} students, back in {$disabled} classes.")
            ->assertExitCode(0);

        $this->assertSame(0, DB::table('students')->where('is_active', 0)->count());
        $this->assertSame(1, (int) DB::table('student_class_enrollments')->where('id', $this->inst['e2'])->value('is_active'));
        $this->assertSame(0, DB::table('student_auto_disables')->whereNull('reactivated_at')->count());
    }

    public function test_the_job_keeps_a_record_with_classes_last_attendance_and_payment(): void
    {
        $this->runOldEnrollmentWithoutAttendance();

        $record = DB::table('student_auto_disables')->where('student_id', $this->inst['s2'])->first();
        $this->assertNotNull($record);
        $classes = json_decode($record->classes, true);
        $this->assertSame($this->inst['e2'], $classes[0]['enrollment_id']);
        $this->assertNull($record->last_attendance_at);   // S2 never came
    }

    public function test_staff_see_the_list_pdf_and_dashboard_button_and_can_reactivate(): void
    {
        $this->runOldEnrollmentWithoutAttendance();
        Carbon::setTestNow('2026-11-04 08:00:00');

        $name = DB::table('students')->where('id', $this->inst['s2'])->value('initial_name');

        $this->actingAs($this->inst['cashier'])->get('/auto-disabled-students')
            ->assertOk()->assertSee($name)->assertSee('Re-activate');
        $this->actingAs($this->inst['cashier'])->get('/auto-disabled-students?search=zzz')
            ->assertOk()->assertDontSee($name);
        $this->actingAs($this->inst['cashier'])->get('/auto-disabled-students/pdf')
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->inst['admin'])->get('/dashboard')
            ->assertOk()->assertSee('Auto-disabled students');

        $id = DB::table('student_auto_disables')->value('id');
        $this->actingAs($this->inst['cashier'])->post('/auto-disabled-students/' . $id . '/reactivate')
            ->assertSessionHas('success');

        $this->assertSame(1, (int) DB::table('students')->where('id', $this->inst['s2'])->value('is_active'));
        $this->assertSame(0, (int) DB::table('students')->where('id', $this->inst['s2'])->value('student_disable'));
        $this->assertSame(1, (int) DB::table('student_class_enrollments')->where('id', $this->inst['e2'])->value('is_active'));
        $this->assertNull(DB::table('student_class_enrollments')->where('id', $this->inst['e2'])->value('left_at'));
        $this->assertNotNull(DB::table('student_auto_disables')->where('id', $id)->value('reactivated_at'));

        // twice: refused
        $this->actingAs($this->inst['cashier'])->post('/auto-disabled-students/' . $id . '/reactivate')
            ->assertSessionHas('error');
    }
}
