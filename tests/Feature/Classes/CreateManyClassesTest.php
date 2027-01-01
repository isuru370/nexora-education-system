<?php

namespace Tests\Feature\Classes;

use App\Models\ClassPaymentConfig;
use App\Models\StudentClass;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * "Add many classes": one teacher / subject for several grades, each made
 * like a single new class.
 */
class CreateManyClassesTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private array $g = [];
    private int $theory;
    private int $revision;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();

        foreach ([6, 7, 11] as $grade) {
            $this->g[$grade] = DB::table('grades')->insertGetId(['grade_name' => 'Grade ' . $grade, 'is_active' => true]);
        }
        $this->theory = (int) DB::table('class_categories')->where('category_name', 'Theory')->value('id');
        $this->revision = DB::table('class_categories')->insertGetId(['category_name' => 'Revision', 'code' => 'RV', 'is_active' => true]);
    }

    private function save(array $rows, array $extra = [])
    {
        return $this->actingAs($this->inst['admin'])->post(route('student-classes.store-many'), $extra + [
            'branch_id' => $this->inst['b1'],
            'teacher_id' => DB::table('teachers')->value('id'),
            'subject_id' => DB::table('subjects')->value('id'),
            'medium' => 'English',
            'class_type' => 'offline',
            'is_active' => 1,
            'rows' => $rows,
        ]);
    }

    private function row(int $grade, array $fees, array $pct = [70, 0, 30], bool $use = true): array
    {
        return [
            'use' => $use ? 1 : null, 'grade_id' => $this->g[$grade], 'class_name' => "Maths G$grade (2027)",
            'teacher_percentage' => $pct[0], 'organizer_percentage' => $pct[1], 'institution_percentage' => $pct[2],
            'fees' => $fees,
        ];
    }

    public function test_page_opens(): void
    {
        $this->actingAs($this->inst['admin'])->get(route('student-classes.create-many'))
            ->assertOk()->assertSee('Grade 11')->assertSee('Revision fee');
    }

    public function test_creates_one_class_per_ticked_grade_with_its_own_fees_and_percentages(): void
    {
        $this->save([
            $this->g[6] => $this->row(6, [$this->theory => 1500, $this->revision => '']),
            $this->g[7] => $this->row(7, [$this->theory => 1600], [70, 0, 30], false),   // not ticked
            $this->g[11] => $this->row(11, [$this->theory => 2500, $this->revision => 2000], [75, 0, 25]),
        ])->assertSessionHasNoErrors()->assertRedirect(route('student-classes.index'))->assertSessionHas('success');

        $g6 = StudentClass::where('grade_id', $this->g[6])->firstOrFail();
        $g11 = StudentClass::where('grade_id', $this->g[11])->firstOrFail();
        $this->assertFalse(StudentClass::where('grade_id', $this->g[7])->exists());

        $this->assertTrue((bool) $g6->is_active);
        $this->assertTrue((bool) $g6->is_ongoing);
        $this->assertSame('Maths G6 (2027)', $g6->class_name);

        $config = ClassPaymentConfig::where('student_class_id', $g11->id)->firstOrFail();
        $this->assertTrue((bool) $config->is_active);
        $this->assertSame(75.0, (float) $config->teacher_percentage);

        // G6: Theory only (revision empty). G11: both, as "Normal"
        $fees = fn (StudentClass $class) => DB::table('class_category_fees as f')
            ->join('class_category_fee_options as o', 'o.class_category_fee_id', '=', 'f.id')
            ->where('f.student_class_id', $class->id)->whereNull('f.deleted_at')
            ->orderBy('f.class_category_id')->pluck('o.fee', 'f.class_category_id')->map(fn ($fee) => (float) $fee)->all();

        $this->assertSame([$this->theory => 1500.0], $fees($g6));
        $this->assertSame([$this->theory => 2500.0, $this->revision => 2000.0], $fees($g11));
        $this->assertSame(['Normal'], DB::table('class_category_fee_options as o')->join('class_category_fees as f', 'f.id', '=', 'o.class_category_fee_id')->where('f.student_class_id', $g11->id)->distinct()->pluck('o.label')->all());
    }

    public function test_one_bad_row_saves_nothing(): void
    {
        $before = StudentClass::count();

        $this->save([
            $this->g[6] => $this->row(6, [$this->theory => 1500]),
            $this->g[11] => $this->row(11, [$this->theory => 2500], [70, 0, 20]),   // 90%
        ])->assertSessionHasErrors('rows.' . $this->g[11] . '.institution_percentage');

        $this->assertSame($before, StudentClass::count());
    }

    public function test_a_grade_needs_a_fee_and_one_grade_must_be_ticked(): void
    {
        $this->save([$this->g[6] => $this->row(6, [$this->theory => ''])])
            ->assertSessionHasErrors('rows.' . $this->g[6] . '.fees');

        $this->save([$this->g[6] => $this->row(6, [$this->theory => 1000], [70, 0, 30], false)])
            ->assertSessionHasErrors('rows');
    }

    public function test_an_existing_active_class_of_the_grade_stops_the_save(): void
    {
        $this->save([$this->g[6] => $this->row(6, [$this->theory => 1500])])->assertSessionHasNoErrors();
        $count = StudentClass::count();

        $this->save([
            $this->g[6] => $this->row(6, [$this->theory => 1500]),
            $this->g[7] => $this->row(7, [$this->theory => 1500]),
        ])->assertSessionHasErrors('rows.' . $this->g[6] . '.grade_id');

        $this->assertSame($count, StudentClass::count());
    }

    public function test_organizer_percentage_needs_an_organizer(): void
    {
        $this->save([$this->g[6] => $this->row(6, [$this->theory => 1500], [60, 10, 30])])
            ->assertSessionHasErrors('organizer_id');
    }

    public function test_cashier_cannot_open_it(): void
    {
        $this->actingAs($this->inst['cashier'])->get(route('student-classes.create-many'))->assertForbidden();
    }
}
