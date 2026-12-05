<?php

namespace Tests\Feature\Student;

use App\Models\Student;
use App\Services\Web\Student\StudentAdmissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * A student registered with the admission fee (on the phone, 10 Nov) and
 * edited on the web in December: the fee stays in November's collection,
 * with the cashier who took it. Editing the student did move it to the
 * edit's date before.
 */
class AdmissionEditKeepsPaidDateTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $admission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();
        $this->admission = DB::table('admissions')->insertGetId(['name' => 'New', 'amount' => 1000, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->actingAs($this->inst['admin']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pay(string $status, string $paidAt): int
    {
        return DB::table('admission_payments')->insertGetId([
            'branch_id' => $this->inst['b1'], 'student_id' => $this->inst['s1'], 'admission_id' => $this->admission,
            'amount' => 1000, 'payment_method' => 'cash', 'status' => $status, 'paid_at' => $paidAt,
            'receipt_number' => 'REC-000900', 'user_id' => $this->inst['cashier']->id, 'created_at' => $paidAt, 'updated_at' => $paidAt,
        ]);
    }

    private function editOnWeb(): void
    {
        app(StudentAdmissionService::class)->syncAdmissionPayment(Student::findOrFail($this->inst['s1']), true, $this->admission);
    }

    public function test_a_paid_admission_keeps_its_date_and_cashier_when_the_student_is_edited(): void
    {
        $id = $this->pay('paid', '2026-11-10 10:15:00');

        $this->editOnWeb();
        $this->editOnWeb();

        $row = DB::table('admission_payments')->find($id);
        $this->assertSame('2026-11-10 10:15:00', Carbon::parse($row->paid_at)->format('Y-m-d H:i:s'));
        $this->assertSame($this->inst['cashier']->id, (int) $row->user_id);
        $this->assertSame(1, DB::table('admission_payments')->count());
    }

    public function test_a_cancelled_admission_paid_again_is_a_new_payment_today(): void
    {
        $old = $this->pay('cancelled', '2026-11-10 10:15:00');

        $this->editOnWeb();

        $this->assertSame('cancelled', DB::table('admission_payments')->where('id', $old)->value('status'));
        $new = DB::table('admission_payments')->where('id', '!=', $old)->first();
        $this->assertSame('paid', $new->status);
        $this->assertSame('2026-12-05', Carbon::parse($new->paid_at)->toDateString());
        $this->assertSame($this->inst['admin']->id, (int) $new->user_id);
    }

    public function test_no_admission_paid_before_is_taken_today(): void
    {
        $this->editOnWeb();

        $row = DB::table('admission_payments')->first();
        $this->assertSame('paid', $row->status);
        $this->assertSame('2026-12-05', Carbon::parse($row->paid_at)->toDateString());
    }
}
