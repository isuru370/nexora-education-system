<?php

namespace Tests\Feature\Dashboard;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Today's Classes (web dashboard and app dashboard) show the class's grade,
 * so classes with the same name are easy to tell apart.
 */
class TodayClassesGradeTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-13 09:00:00');
        $this->buildInstitute();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_web_dashboard_shows_the_grade(): void
    {
        $this->actingAs($this->inst['admin'])->get('/dashboard')
            ->assertOk()
            ->assertSee('Maths 10 CMB')
            ->assertSee('Grade 10 ·', false);
    }

    public function test_a_grade_that_is_not_a_number_is_shown_as_it_is(): void
    {
        $grade = DB::table('student_classes')->where('id', $this->inst['c1'])->value('grade_id');
        DB::table('grades')->where('id', $grade)->update(['grade_name' => '2028 A/L']);

        $this->actingAs($this->inst['admin'])->get('/dashboard')
            ->assertOk()
            ->assertSee('2028 A/L ·', false)
            ->assertDontSee('Grade 2028 A/L', false);
    }

    public function test_app_dashboard_sends_the_grade(): void
    {
        Sanctum::actingAs($this->inst['admin']);

        $classes = $this->getJson('/api/mobile-dashboard?branch_id=' . $this->inst['b1'])
            ->assertOk()->json('data.today_classes');

        $this->assertNotEmpty($classes);
        $this->assertSame('10', $classes[0]['grade_name']);
    }
}
