<?php

namespace Tests\Feature\Report;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Monthly class attendance: pick one class + category, day by day (came /
 * absent), PDF in landscape. Admin sees every branch, a branch admin only
 * his own; a cashier has no access.
 */
class MonthlyClassAttendanceReportTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();
    }

    protected function filters(array $extra = []): array
    {
        return ['month' => '2026-10-01', 'class_id' => $this->inst['c1'], 'category_fee_id' => $this->inst['f1']] + $extra;
    }

    public function test_one_class_and_category_day_by_day(): void
    {
        $page = $this->actingAs($this->inst['admin'])->get(route('admin.monthly-class-attendance-report.index', $this->filters()));
        $page->assertOk();

        $report = $page->viewData('report');
        $this->assertCount(1, $report['classes']);
        $category = $report['classes'][0]['categories'][0];
        $this->assertSame(['2026-10-06'], $category['dates']);

        $days = collect($category['students'])->pluck('days', 'student_name');
        $this->assertSame(['2026-10-06' => 'P'], $days['A. Silva']);
        $this->assertSame(['2026-10-06' => 'A'], $days['B. Perera']);

        // the other branch's class is not in it
        $this->assertNotContains('Maths 10 KDY', collect($report['classes'])->pluck('class_name'));
    }

    public function test_pdf_and_excel(): void
    {
        $pdf = $this->actingAs($this->inst['admin'])->get(route('admin.monthly-class-attendance-report.pdf', $this->filters()));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringContainsString('class-attendance-2026-10-maths-10-cmb-theory.pdf', $pdf->headers->get('content-disposition'));

        $this->actingAs($this->inst['admin'])
            ->get(route('admin.monthly-class-attendance-report.export', $this->filters()))
            ->assertOk();
    }

    public function test_branch_admin_sees_only_his_branch(): void
    {
        $branchAdmin = $this->makeRoleUser('BRANCH_ADMIN', $this->inst['b1']);

        $page = $this->actingAs($branchAdmin)->get(route('admin.monthly-class-attendance-report.index', ['month' => '2026-10-01']));
        $page->assertOk();
        $names = collect($page->viewData('report')['classes'])->pluck('class_name');
        $this->assertContains('Maths 10 CMB', $names);
        $this->assertNotContains('Maths 10 KDY', $names);
        $this->assertSame([$this->inst['c1']], $page->viewData('classOptions')->pluck('id')->all());

        $this->actingAs($branchAdmin)
            ->get(route('admin.monthly-class-attendance-report.pdf', ['month' => '2026-10-01', 'class_id' => $this->inst['c2']]))
            ->assertForbidden();
    }

    public function test_cashier_has_no_access(): void
    {
        $this->actingAs($this->inst['cashier'])
            ->get(route('admin.monthly-class-attendance-report.index'))
            ->assertForbidden();
    }

    public function test_month_fee_status_next_to_attendance(): void
    {
        // a third student whose fee option was deleted: not "Paid"
        $gone = \Illuminate\Support\Facades\DB::table('class_category_fee_options')->insertGetId([
            'class_category_fee_id' => $this->inst['f1'], 'label' => 'Old', 'fee' => 1500, 'is_default' => 0, 'deleted_at' => now(),
        ]);
        $s = \Illuminate\Support\Facades\DB::table('students')->insertGetId([
            'custom_id' => 'S9', 'branch_id' => $this->inst['b1'], 'initial_name' => 'C. Nofee', 'full_name' => 'C. Nofee',
            'guardian_mobile' => '0770000000', 'grade_id' => \Illuminate\Support\Facades\DB::table('grades')->value('id'),
            'img_url' => '', 'permanent_qr_active' => 1, 'is_active' => 1,
        ]);
        \Illuminate\Support\Facades\DB::table('student_class_enrollments')->insert([
            'branch_id' => $this->inst['b1'], 'student_id' => $s, 'student_class_id' => $this->inst['c1'],
            'class_category_fee_id' => $this->inst['f1'], 'class_category_fee_option_id' => $gone,
            'is_active' => 1, 'is_free_card' => 0, 'enrolled_at' => '2026-01-01',
        ]);

        $page = $this->actingAs($this->inst['admin'])->get(route('admin.monthly-class-attendance-report.index', $this->filters()));
        $category = $page->viewData('report')['classes'][0]['categories'][0];
        $rows = collect($category['students'])->keyBy('student_name');

        // A. Silva came and paid October (Rs. 2,000 on 05 Oct)
        $this->assertSame('paid', $rows['A. Silva']['fee_status']);
        $this->assertEquals(2000, $rows['A. Silva']['fee_paid']);
        $this->assertSame('05 Oct', $rows['A. Silva']['fee_paid_on']);

        // B. Perera did not come and did not pay
        $this->assertContains($rows['B. Perera']['fee_status'], ['unpaid', 'noattend']);
        $this->assertSame('nofee', $rows['C. Nofee']['fee_status']);
        $this->assertSame('No fee set', $rows['C. Nofee']['fee_label']);

        $this->assertSame(1, $category['fees']['paid']);
        $this->assertEquals(2000, $category['fees']['collected']);
        $this->assertSame(0, $category['fees']['came_not_paid']);

        $page->assertSee('Oct Fee')->assertSee('No fee set');
    }
}
