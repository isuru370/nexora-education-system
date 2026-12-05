<?php

namespace Tests\Feature\Student;

use App\Services\Web\Student\StudentCustomIdService;
use App\Support\StudentIdFormat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Nexora Admin > Student ID: each institute's own letters for new student
 * IDs ("SA" by default). The IDs given before stay as they are.
 */
class StudentIdFormatTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $grade;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();
        $this->grade = (int) DB::table('grades')->value('id');   // "10"
    }

    private function addStudent(string $customId): void
    {
        DB::table('students')->insert([
            'custom_id' => $customId, 'branch_id' => $this->inst['b1'], 'initial_name' => 'X', 'full_name' => 'X',
            'grade_id' => $this->grade, 'img_url' => '', 'is_active' => 1, 'guardian_mobile' => '0770000000',
        ]);
    }

    public function test_sa_by_default(): void
    {
        $this->assertSame('SA', StudentIdFormat::prefix());
        $this->assertSame('SA10001', app(StudentCustomIdService::class)->generate($this->grade));
    }

    public function test_an_institutes_own_letters_start_from_001_and_old_ids_stay(): void
    {
        $this->addStudent('SA10007');
        StudentIdFormat::save('sv');

        $ids = app(StudentCustomIdService::class);
        $this->assertSame('SV10001', $ids->generate($this->grade));
        $this->addStudent('SV10001');
        $this->assertSame('SV10002', $ids->generate($this->grade));

        $this->assertSame(1, DB::table('students')->where('custom_id', 'SA10007')->count());
    }

    public function test_super_admin_sets_it_and_others_cannot(): void
    {
        $this->actingAs($this->makeRoleUser('SUPER_ADMIN'));

        $this->get(route('student-id-format.index'))->assertOk()->assertSee('SA10001');

        $this->put(route('student-id-format.update'), ['prefix' => 'sv1'])->assertSessionHasErrors('prefix');
        $this->put(route('student-id-format.update'), ['prefix' => 'SAVID'])->assertSessionHasErrors('prefix');
        $this->assertSame('SA', StudentIdFormat::prefix());

        $this->put(route('student-id-format.update'), ['prefix' => ' sv '])
            ->assertRedirect(route('student-id-format.index'));
        $this->assertSame('SV', StudentIdFormat::prefix());
        $this->get(route('student-id-format.index'))->assertSee('SV10001');

        $this->actingAs($this->inst['admin'])->get(route('student-id-format.index'))->assertForbidden();
    }
}
