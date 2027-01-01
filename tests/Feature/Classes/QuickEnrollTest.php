<?php

namespace Tests\Feature\Classes;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Quick enroll page: one student into many classes at once.
 */
class QuickEnrollTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $student;
    private int $c2;
    private int $f2;
    private int $o2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();
        $i = $this->inst;
        $grade = (int) DB::table('student_classes')->where('id', $i['c1'])->value('grade_id');

        // a student with only an initial name
        $this->student = DB::table('students')->insertGetId([
            'custom_id' => 'SD05003', 'branch_id' => $i['b1'], 'initial_name' => 'K. Perera', 'full_name' => '',
            'guardian_mobile' => '0771234567', 'grade_id' => $grade, 'img_url' => '', 'permanent_qr_active' => 1, 'is_active' => 1,
        ]);

        // a second class in the same branch and grade, copied from c1
        $class = (array) DB::table('student_classes')->where('id', $i['c1'])->first();
        unset($class['id']);
        $this->c2 = DB::table('student_classes')->insertGetId(['class_name' => 'Science G8'] + $class);
        $fee = (array) DB::table('class_category_fees')->where('id', $i['f1'])->first();
        unset($fee['id']);
        $this->f2 = DB::table('class_category_fees')->insertGetId(['student_class_id' => $this->c2] + $fee);
        $option = (array) DB::table('class_category_fee_options')->where('id', $i['o1'])->first();
        unset($option['id']);
        $this->o2 = DB::table('class_category_fee_options')->insertGetId(['class_category_fee_id' => $this->f2] + $option);

        $this->actingAs($i['admin']);
    }

    public function test_search_shows_the_initial_name_when_there_is_no_full_name(): void
    {
        $this->getJson(route('students.search', ['q' => 'SD05003']))
            ->assertOk()
            ->assertJsonPath('0.text', fn ($text) => str_starts_with($text, 'SD05003 - K. Perera'));
    }

    public function test_page_student_card_and_classes_load(): void
    {
        $this->get(route('student-class-enrollments.quick.page'))->assertOk()->assertSee('Quick Enroll');

        $this->getJson(route('student-class-enrollments.quick.student', $this->student))
            ->assertOk()->assertJsonPath('name', 'K. Perera')->assertJsonPath('enrollments', []);

        $grade = DB::table('students')->where('id', $this->student)->value('grade_id');
        $classes = $this->getJson(route('student-class-enrollments.quick.classes', ['grade_id' => $grade]))->assertOk()->json();
        $this->assertContains($this->c2, array_column($classes, 'id'));
        $this->assertNotEmpty($classes[0]['categories'][0]['options']);
    }

    public function test_enrolls_into_many_classes_at_once_with_a_new_fee(): void
    {
        $this->postJson(route('student-class-enrollments.quick.store'), [
            'student_id' => $this->student,
            'items' => [
                ['student_class_id' => $this->inst['c1'], 'class_category_fee_id' => $this->inst['f1'], 'class_category_fee_option_id' => $this->inst['o1']],
                ['student_class_id' => $this->c2, 'class_category_fee_id' => $this->f2, 'new_fee_option' => ['label' => 'Half card', 'fee' => 500]],
            ],
        ])->assertOk()->assertJsonPath('message', 'Enrolled into 2 classes.')
            ->assertJsonCount(2, 'student.enrollments');

        $this->assertSame(2, DB::table('student_class_enrollments')->where('student_id', $this->student)->where('is_active', true)->count());
        $this->assertDatabaseHas('class_category_fee_options', ['class_category_fee_id' => $this->f2, 'label' => 'Half card']);
    }

    public function test_one_bad_class_saves_nothing(): void
    {
        // already enrolled with this option in c1 -> error for item 1, c2 not saved either
        $this->postJson(route('student-class-enrollments.quick.store'), [
            'student_id' => $this->student,
            'items' => [['student_class_id' => $this->inst['c1'], 'class_category_fee_id' => $this->inst['f1'], 'class_category_fee_option_id' => $this->inst['o1']]],
        ])->assertOk();

        $this->postJson(route('student-class-enrollments.quick.store'), [
            'student_id' => $this->student,
            'items' => [
                ['student_class_id' => $this->c2, 'class_category_fee_id' => $this->f2, 'class_category_fee_option_id' => $this->o2],
                ['student_class_id' => $this->inst['c1'], 'class_category_fee_id' => $this->inst['f1'], 'class_category_fee_option_id' => $this->inst['o1']],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('items.1');

        $this->assertFalse(DB::table('student_class_enrollments')->where('student_id', $this->student)->where('student_class_id', $this->c2)->exists());
    }

    public function test_a_fee_option_is_needed_and_cashier_cannot_use_it(): void
    {
        $this->postJson(route('student-class-enrollments.quick.store'), [
            'student_id' => $this->student,
            'items' => [['student_class_id' => $this->c2, 'class_category_fee_id' => $this->f2]],
        ])->assertStatus(422);

        $this->actingAs($this->inst['cashier'])->get(route('student-class-enrollments.quick.page'))->assertForbidden();
    }
}
