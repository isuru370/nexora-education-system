<?php

namespace Tests\Feature\Classes;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Mobile app: a half card / special fee typed while adding a student to a
 * class becomes a fee option of that class (or the same one is reused).
 */
class EnrollWithNewFeeOptionTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();
        $this->student = DB::table('students')->insertGetId([
            'custom_id' => 'S9', 'branch_id' => $this->inst['b1'], 'initial_name' => 'C. Fernando', 'full_name' => 'C. Fernando',
            'guardian_mobile' => '0771234567', 'grade_id' => DB::table('grades')->value('id'), 'img_url' => '',
            'permanent_qr_active' => 1, 'is_active' => 1,
        ]);
        Sanctum::actingAs($this->inst['admin']);
    }

    private function enroll(array $extra, ?int $student = null)
    {
        return $this->postJson('/api/student-class-enrollments', $extra + [
            'student_id' => $student ?? $this->student,
            'student_class_id' => $this->inst['c1'],
            'class_category_fee_id' => $this->inst['f1'],
            'is_free_card' => false,
        ]);
    }

    public function test_a_new_fee_makes_a_fee_option_and_enrolls_with_it(): void
    {
        $before = DB::table('class_category_fee_options')->count();

        $response = $this->enroll(['new_fee_option' => ['label' => 'Half card', 'fee' => 750, 'reason' => 'Sibling']])
            ->assertCreated()
            ->assertJsonPath('data.fee_option_label', 'Half card');

        $this->assertSame($before + 1, DB::table('class_category_fee_options')->count());
        $option = DB::table('class_category_fee_options')->where('label', 'Half card')->first();
        $this->assertSame((int) $this->inst['f1'], (int) $option->class_category_fee_id);
        $this->assertSame(750.0, (float) $option->fee);
        $this->assertFalse((bool) $option->is_default);
        $this->assertSame((int) $option->id, (int) $response->json('data.class_category_fee_option_id'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'created_while_enrolling', 'record_id' => $option->id]);
    }

    public function test_the_same_label_and_fee_is_reused(): void
    {
        $this->enroll(['new_fee_option' => ['label' => 'Half card', 'fee' => 750]])->assertCreated();

        $other = DB::table('students')->insertGetId([
            'custom_id' => 'S10', 'branch_id' => $this->inst['b1'], 'initial_name' => 'D. Silva', 'full_name' => 'D. Silva',
            'guardian_mobile' => '0771234567', 'grade_id' => DB::table('grades')->value('id'), 'img_url' => '',
            'permanent_qr_active' => 1, 'is_active' => 1,
        ]);
        $this->enroll(['new_fee_option' => ['label' => 'half CARD', 'fee' => '750.00']], $other)->assertCreated();

        $this->assertSame(1, DB::table('class_category_fee_options')->where('fee', 750)->count());
    }

    public function test_label_is_made_when_empty_and_fee_is_needed(): void
    {
        $this->enroll(['new_fee_option' => ['fee' => 1200]])->assertCreated()
            ->assertJsonPath('data.fee_option_label', 'Special 1,200.00');

        $this->enroll(['new_fee_option' => ['label' => 'X']])->assertStatus(422);
    }

    public function test_choosing_an_existing_option_still_works_and_one_is_needed(): void
    {
        $this->enroll([])->assertStatus(422)->assertJsonValidationErrors('class_category_fee_option_id');
        $this->enroll(['class_category_fee_option_id' => $this->inst['o1']])->assertCreated();
    }

    public function test_change_an_enrollment_to_a_new_fee(): void
    {
        $this->patchJson('/api/student-class-enrollments/' . $this->inst['e1'], [
            'class_category_fee_id' => $this->inst['f1'],
            'new_fee_option' => ['label' => 'Special', 'fee' => 900],
        ])->assertOk();

        $option = DB::table('class_category_fee_options')->where('label', 'Special')->value('id');
        $this->assertSame((int) $option, (int) DB::table('student_class_enrollments')->where('id', $this->inst['e1'])->value('class_category_fee_option_id'));
    }
}
