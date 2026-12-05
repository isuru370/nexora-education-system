<?php

namespace Tests\Feature\ClassSchedule;

use App\Models\ClassAutoStop;
use App\Services\Web\ClassSchedule\ClassAutoStopService;
use App\Support\ClassAutoStopRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Stopped Classes: Maths 10 CMB (Tuesdays) held on 6 Oct, then cancelled
 * every Tuesday 13 Oct - 1 Dec (8 class days). Today = Sat 5 Dec 2026.
 */
class ClassAutoStopTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $pattern;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 01:10:00');
        $this->buildInstitute();

        $c1 = $this->inst['c1'];
        DB::table('student_classes')->where('id', $c1)->update(['is_ongoing' => 1]);
        $this->pattern = (int) DB::table('class_schedule_patterns')->where('student_class_id', $c1)->value('id');
        DB::table('class_schedules')->where('student_class_id', $c1)->where('status', '!=', 'completed')->delete();

        $day = Carbon::parse('2026-10-13');
        while ($day->lte(Carbon::parse('2026-12-15'))) {
            DB::table('class_schedules')->insert([
                'branch_id' => $this->inst['b1'], 'class_schedule_pattern_id' => $this->pattern, 'student_class_id' => $c1,
                'class_category_fee_id' => $this->inst['f1'], 'class_date' => $day->toDateString(), 'day_of_week' => 'tuesday',
                'start_time' => '15:00', 'end_time' => '17:00', 'is_active' => 1,
                'status' => $day->lt(Carbon::today()) ? 'cancelled' : 'scheduled',
            ]);
            $day->addWeek();
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function dayStatus(string $date): ?string
    {
        return DB::table('class_schedules')->where('student_class_id', $this->inst['c1'])->whereDate('class_date', $date)->value('status');
    }

    public function test_dry_run_lists_and_changes_nothing(): void
    {
        $this->artisan('classes:stop-cancelled --dry-run')
            ->expectsOutputToContain('1 class(es) would be stopped')
            ->assertSuccessful();

        $this->assertSame(0, ClassAutoStop::count());
        $this->assertSame(1, (int) DB::table('student_classes')->where('id', $this->inst['c1'])->value('is_active'));
    }

    public function test_eight_cancelled_class_days_in_a_row_stop_the_class(): void
    {
        $this->artisan('classes:stop-cancelled')->assertSuccessful();

        $class = DB::table('student_classes')->find($this->inst['c1']);
        $this->assertSame(0, (int) $class->is_active);
        $this->assertSame(0, (int) $class->is_ongoing);
        $this->assertSame(0, (int) DB::table('class_schedule_patterns')->where('id', $this->pattern)->value('is_active'));

        // the coming days are cancelled, the days before stay as they were
        $this->assertSame('cancelled', $this->dayStatus('2026-12-08'));
        $this->assertSame(ClassAutoStopService::REASON, DB::table('class_schedules')->where('student_class_id', $this->inst['c1'])->whereDate('class_date', '2026-12-15')->value('cancel_reason'));
        $this->assertSame('completed', $this->dayStatus('2026-10-06'));

        $stop = ClassAutoStop::firstOrFail();
        $this->assertSame(8, $stop->cancelled_days);
        $this->assertSame('2026-10-13', $stop->first_cancelled_date->toDateString());
        $this->assertSame('2026-12-01', $stop->last_cancelled_date->toDateString());
        $this->assertSame('2026-10-06', $stop->last_held_date->toDateString());

        // enrollments are not touched
        $this->assertSame(1, (int) DB::table('student_class_enrollments')->where('id', $this->inst['e1'])->value('is_active'));
    }

    public function test_a_class_held_in_the_last_eight_days_or_days_closed_by_promote_are_not_stopped(): void
    {
        DB::table('class_schedules')->where('student_class_id', $this->inst['c1'])->whereDate('class_date', '2026-11-24')->update(['status' => 'completed']);
        $this->artisan('classes:stop-cancelled');
        $this->assertSame(0, ClassAutoStop::count());

        // 8 cancelled, but one by Promote Class: only 7 counted (and 6 Oct was held)
        DB::table('class_schedules')->where('student_class_id', $this->inst['c1'])->whereDate('class_date', '2026-11-24')
            ->update(['status' => 'cancelled', 'cancel_reason' => 'Class promoted']);
        $this->artisan('classes:stop-cancelled');
        $this->assertSame(0, ClassAutoStop::count());
        $this->assertSame(1, (int) DB::table('student_classes')->where('id', $this->inst['c1'])->value('is_active'));
    }

    public function test_the_setting_changes_the_number_or_switches_it_off(): void
    {
        ClassAutoStopRule::save(0);
        $this->artisan('classes:stop-cancelled')->expectsOutputToContain('Off');
        $this->assertSame(0, ClassAutoStop::count());

        ClassAutoStopRule::save(9);   // only 8 cancelled in a row
        $this->artisan('classes:stop-cancelled');
        $this->assertSame(0, ClassAutoStop::count());

        $this->actingAs($this->inst['admin'])->put(route('stopped-classes.settings'), ['days' => 8])->assertSessionHas('success');
        $this->assertSame(8, ClassAutoStopRule::days());
        $this->actingAs($this->makeRoleUser('BRANCH_ADMIN', $this->inst['b1']))->put(route('stopped-classes.settings'), ['days' => 3])->assertForbidden();
        $this->assertSame(8, ClassAutoStopRule::days());
    }

    public function test_a_branch_admin_sees_it_and_makes_the_class_active_again(): void
    {
        $this->artisan('classes:stop-cancelled');
        $stop = ClassAutoStop::firstOrFail();
        $branchAdmin = $this->makeRoleUser('BRANCH_ADMIN', $this->inst['b1']);

        $this->actingAs($branchAdmin)->get(route('stopped-classes.index'))->assertOk()->assertSee('Maths 10 CMB')->assertSee('Stopped');
        $this->actingAs($branchAdmin)->get('/dashboard')->assertSee('class(es) stopped after 8 cancelled class days');

        $this->actingAs($branchAdmin)->post(route('stopped-classes.reactivate', $stop))->assertSessionHas('success');

        $class = DB::table('student_classes')->find($this->inst['c1']);
        $this->assertSame(1, (int) $class->is_active);
        $this->assertSame(1, (int) $class->is_ongoing);
        $this->assertSame(1, (int) DB::table('class_schedule_patterns')->where('id', $this->pattern)->value('is_active'));
        $this->assertSame('scheduled', $this->dayStatus('2026-12-08'));
        $this->assertSame('reactivated', $stop->fresh()->status);

        // the next night: the old cancelled days do not stop it again
        Carbon::setTestNow('2026-12-06 01:10:00');
        $this->artisan('classes:stop-cancelled');
        $this->assertSame(1, ClassAutoStop::count());
        $this->assertSame(1, (int) DB::table('student_classes')->where('id', $this->inst['c1'])->value('is_active'));
    }

    public function test_other_branches_and_cashiers_cannot(): void
    {
        $this->artisan('classes:stop-cancelled');
        $stop = ClassAutoStop::firstOrFail();

        $this->actingAs($this->inst['cashier'])->get(route('stopped-classes.index'))->assertForbidden();

        $other = $this->makeRoleUser('BRANCH_ADMIN', $this->inst['b2']);
        $this->actingAs($other)->get(route('stopped-classes.index'))->assertOk()->assertDontSee('Maths 10 CMB');
        $this->actingAs($other)->post(route('stopped-classes.reactivate', $stop))->assertForbidden();
        $this->assertSame('stopped', $stop->fresh()->status);
    }
}
