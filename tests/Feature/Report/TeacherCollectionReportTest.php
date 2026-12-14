<?php

namespace Tests\Feature\Report;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * The Teacher Collection report goes to teachers, so it must not carry the
 * guardian's phone number.
 */
class TeacherCollectionReportTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    public function test_the_report_has_no_guardian_mobile(): void
    {
        $this->buildInstitute();
        \Illuminate\Support\Facades\DB::table('teacher_branches')->insertOrIgnore(['teacher_id' => $this->inst['teacher'], 'branch_id' => $this->inst['b1']]);

        $query = ['teacher_id' => $this->inst['teacher'], 'from' => '2026-10-01', 'to' => '2026-10-31'];

        $page = $this->actingAs($this->inst['admin'])->get(route('reports.teacher-collection.index', $query));
        $page->assertSessionHasNoErrors()->assertOk()->assertSee('R1')->assertDontSee('0771234567')->assertDontSee('Guardian Mobile');

        $excel = $this->actingAs($this->inst['admin'])->get(route('reports.teacher-collection.export', $query + ['format' => 'excel']));
        $excel->assertOk();
    }
}
