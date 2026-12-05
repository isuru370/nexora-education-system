<?php

namespace Tests\Feature\ClassSchedule;

use App\Models\ClassSchedulePattern;
use App\Services\Web\ClassSchedule\ClassSchedulePatternService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Class Schedule > Change Timetable: a new day / time / hall from a date.
 *
 * Today = Sat 5 Dec 2026. Branch b1:
 *   Maths 10 CMB   Tuesday  15:00-17:00  Hall A  (to 31 Dec)
 *   Science 10     Thursday 15:00-17:00  Hall B  (to 31 Dec)
 * The new timetable starts Tue 8 Dec.
 */
class TimetableChangeTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $hallA;
    private int $hallB;
    private int $maths;      // pattern
    private int $science;    // pattern
    private int $scienceClass;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 08:00:00');
        $this->buildInstitute();
        $b1 = $this->inst['b1'];

        $hall = fn (string $code) => DB::table('class_halls')->insertGetId([
            'branch_id' => $b1, 'code' => $code, 'hall_name' => 'Hall ' . $code, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->hallA = $hall('A');
        $this->hallB = $hall('B');

        $this->maths = (int) DB::table('class_schedule_patterns')->where('student_class_id', $this->inst['c1'])->value('id');
        DB::table('class_schedule_patterns')->where('id', $this->maths)->update(['class_hall_id' => $this->hallA]);

        $this->scienceClass = DB::table('student_classes')->insertGetId([
            'branch_id' => $b1, 'class_name' => 'Science 10', 'teacher_id' => DB::table('teachers')->value('id'),
            'subject_id' => DB::table('subjects')->value('id'), 'grade_id' => DB::table('grades')->value('id'), 'is_active' => 1,
        ]);
        $fee = DB::table('class_category_fees')->insertGetId(['student_class_id' => $this->scienceClass, 'class_category_id' => DB::table('class_categories')->value('id')]);
        $this->science = DB::table('class_schedule_patterns')->insertGetId([
            'branch_id' => $b1, 'student_class_id' => $this->scienceClass, 'class_category_fee_id' => $fee, 'class_hall_id' => $this->hallB,
            'start_date' => '2026-11-01', 'end_date' => '2026-12-31', 'start_time' => '15:00:00', 'end_time' => '17:00:00',
            'class_day' => 'thursday', 'is_active' => 1,
        ]);

        $this->actingAs($this->inst['admin']);
        $patterns = app(ClassSchedulePatternService::class);
        $patterns->generateRecurringSchedules(ClassSchedulePattern::findOrFail($this->maths));
        $patterns->generateRecurringSchedules(ClassSchedulePattern::findOrFail($this->science));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function save(array $changes, array $extra = [])
    {
        return $this->post(route('class-schedules.timetable.store'), [
            'branch_id' => $this->inst['b1'], 'from' => '2026-12-08', 'until' => '2027-12-31', 'continue_others' => 1,
            'changes' => $changes,
        ] + $extra);
    }

    private function dates(int $classId, ?string $from = null): array
    {
        return DB::table('class_schedules')->whereNull('deleted_at')->where('student_class_id', $classId)
            ->when($from, fn ($q) => $q->whereDate('class_date', '>=', $from))
            ->orderBy('class_date')->get()
            ->map(fn ($s) => Carbon::parse($s->class_date)->toDateString() . ' ' . substr($s->start_time, 0, 5) . ' ' . $s->class_hall_id)
            ->all();
    }

    public function test_the_page_lists_the_branchs_weekly_classes(): void
    {
        $this->get(route('class-schedules.timetable', ['branch_id' => $this->inst['b1']]))
            ->assertOk()
            ->assertSee('Maths 10 CMB')
            ->assertSee('Science 10')
            ->assertSee('Hall A');
    }

    public function test_a_class_moves_to_a_new_day_time_and_hall_from_the_date(): void
    {
        // Sat 5 Dec is before the new timetable: a Tuesday 1 Dec class stays
        $this->save([
            $this->maths => ['class_day' => 'wednesday', 'start_time' => '18:00', 'end_time' => '20:00', 'class_hall_id' => $this->hallA],
            $this->science => ['class_day' => 'thursday', 'start_time' => '15:00', 'end_time' => '17:00', 'class_hall_id' => $this->hallB],
        ])->assertRedirect()->assertSessionHas('success');

        // the old weekly schedule ends the day before, the new one runs to the end date
        $old = DB::table('class_schedule_patterns')->find($this->maths);
        $this->assertSame('2026-12-07', Carbon::parse($old->end_date)->toDateString());
        $new = DB::table('class_schedule_patterns')->where('student_class_id', $this->inst['c1'])->where('id', '!=', $this->maths)->first();
        $this->assertSame('wednesday', $new->class_day);
        $this->assertSame('2026-12-08', Carbon::parse($new->start_date)->toDateString());
        $this->assertSame('2027-12-31', Carbon::parse($new->end_date)->toDateString());

        // from 8 Dec: Wednesdays at 18:00, no Tuesday class left
        $after = $this->dates($this->inst['c1'], '2026-12-08');
        $this->assertSame("2026-12-09 18:00 {$this->hallA}", $after[0]);
        $this->assertStringStartsWith('2027-12-29 18:00', end($after));
        foreach ($after as $row) {
            $this->assertSame('Wednesday', Carbon::parse(substr($row, 0, 10))->format('l'));
        }

        // the unchanged class goes on to the end date
        $this->assertSame('2027-12-31', Carbon::parse(DB::table('class_schedule_patterns')->find($this->science)->end_date)->toDateString());
        $this->assertStringStartsWith('2027-12-30 15:00', last($this->dates($this->scienceClass)));
    }

    public function test_a_class_day_already_marked_stays(): void
    {
        $tuesday = DB::table('class_schedules')->where('student_class_id', $this->inst['c1'])->whereDate('class_date', '2026-12-08')->value('id');
        DB::table('student_attendances')->insert([
            'branch_id' => $this->inst['b1'], 'student_id' => $this->inst['s1'], 'student_class_enrollment_id' => $this->inst['e1'],
            'class_schedule_id' => $tuesday, 'attended_at' => '2026-12-08 15:05:00', 'mark_method' => 'qr_mobile',
        ]);

        $this->save([$this->maths => ['class_day' => 'wednesday', 'start_time' => '18:00', 'end_time' => '20:00', 'class_hall_id' => $this->hallA]])
            ->assertSessionHas('success');

        $this->assertNull(DB::table('class_schedules')->find($tuesday)->deleted_at);
    }

    public function test_two_classes_in_one_hall_at_one_time_are_refused(): void
    {
        $before = $this->dates($this->inst['c1']);

        $this->save([$this->maths => ['class_day' => 'thursday', 'start_time' => '16:00', 'end_time' => '18:00', 'class_hall_id' => $this->hallB]])
            ->assertSessionHasErrors('changes');

        $this->assertSame($before, $this->dates($this->inst['c1']));
        $this->assertSame(1, DB::table('class_schedule_patterns')->where('student_class_id', $this->inst['c1'])->count());
    }

    public function test_two_classes_can_swap_halls(): void
    {
        DB::table('class_schedule_patterns')->where('id', $this->science)->update(['class_day' => 'tuesday']);

        $this->save([
            $this->maths => ['class_day' => 'tuesday', 'start_time' => '15:00', 'end_time' => '17:00', 'class_hall_id' => $this->hallB],
            $this->science => ['class_day' => 'tuesday', 'start_time' => '15:00', 'end_time' => '17:00', 'class_hall_id' => $this->hallA],
        ])->assertSessionHas('success');

        $this->assertSame("2026-12-08 15:00 {$this->hallB}", $this->dates($this->inst['c1'], '2026-12-08')[0]);
    }

    public function test_branch_admins_of_the_branch_only(): void
    {
        $branchAdmin = $this->makeRoleUser('BRANCH_ADMIN', $this->inst['b1']);
        $this->actingAs($branchAdmin)
            ->get(route('class-schedules.timetable', ['branch_id' => $this->inst['b1']]))->assertOk();

        // a branch admin of another branch
        DB::table('branch_users')->where('user_id', $branchAdmin->id)->update(['branch_id' => $this->inst['b2']]);
        $this->actingAs($branchAdmin->fresh())
            ->get(route('class-schedules.timetable', ['branch_id' => $this->inst['b1']]))->assertForbidden();
        $this->actingAs($branchAdmin->fresh())->post(route('class-schedules.timetable.store'), [
            'branch_id' => $this->inst['b1'], 'from' => '2026-12-08', 'until' => '2027-12-31', 'changes' => [],
        ])->assertForbidden();

        $this->actingAs($this->inst['cashier'])->get(route('class-schedules.timetable'))->assertForbidden();
    }
}
