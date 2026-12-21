<?php

namespace Tests\Feature\Staff;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * App "Add new day": a class can have two active patterns after a timetable
 * change (old one to the day before, new one from the change day). The day
 * is checked against the pattern whose dates hold it, not the first one.
 */
class AddClassDayPatternTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    public function test_add_day_uses_the_pattern_of_that_date(): void
    {
        $i = $this->buildInstitute();
        $hall = DB::table('class_halls')->insertGetId(['branch_id' => $i['b1'], 'code' => 'H1', 'hall_name' => 'H1', 'hall_type' => 'normal', 'is_active' => 1]);

        // old pattern ends 2027-02-05, the new one starts 2027-02-06 (the old
        // code took the first pattern, so a February day was refused)
        DB::table('class_schedule_patterns')->where('student_class_id', $i['c1'])->update(['end_date' => '2027-02-05']);
        DB::table('class_schedule_patterns')->insert([
            'branch_id' => $i['b1'], 'student_class_id' => $i['c1'], 'class_category_fee_id' => $i['f1'],
            'start_date' => '2027-02-06', 'end_date' => '2027-02-27', 'start_time' => '15:00:00',
            'end_time' => '17:00:00', 'class_day' => 'saturday', 'is_active' => 1,
        ]);

        Sanctum::actingAs($i['cashier']);

        $day = fn (string $date) => $this->postJson('/api/class-schedule/store', [
            'student_class_id' => $i['c1'], 'class_category_fee_id' => $i['f1'], 'class_hall_id' => $hall,
            'class_date' => $date, 'start_time' => '15:00', 'end_time' => '17:00',
            'day_of_week' => strtolower(date('l', strtotime($date))),
        ]);

        $day('2026-12-19')->assertCreated();
        $day('2027-02-13')->assertCreated();

        $this->assertTrue(DB::table('class_schedules')->whereDate('class_date', '2026-12-19')->exists());
        $this->assertTrue(DB::table('class_schedules')->whereDate('class_date', '2027-02-13')->exists());

        // outside both: the message, not an error in the log
        $day('2027-03-06')->assertStatus(422);
    }
}
