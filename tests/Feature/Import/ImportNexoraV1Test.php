<?php

namespace Tests\Feature\Import;

use App\Support\CardMode;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * An institute from the first Nexora system (one branch, fee on
 * class_category_fees.fee) moved in with nexora:import-nexora-v1.
 */
class ImportNexoraV1Test extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('legacy');

        // the new system as nexora:deploy leaves it
        foreach (['SUPER_ADMIN', 'ADMIN', 'USER'] as $code) {
            DB::table('user_types')->insert(['name' => $code, 'code' => $code, 'is_active' => 1]);
        }
        $this->branch = DB::table('branches')->insertGetId(['name' => 'Main Branch', 'code' => 'MAIN', 'is_active' => 1]);
        DB::table('grades')->insert(['grade_name' => '10', 'is_active' => 1]);
        DB::table('class_categories')->insert(['category_name' => 'Theory', 'code' => 'theory', 'is_active' => 1]);
        $bank = DB::table('banks')->insertGetId(['bank_name' => 'Bank of Ceylon', 'bank_code' => '7010']);
        DB::table('bank_branches')->insert(['id' => 900, 'bank_id' => $bank, 'branch_name' => 'Mirigama', 'branch_code' => '123']);

        $this->oldDatabase();
    }

    private function oldDatabase(): void
    {
        $s = Schema::connection('legacy');
        $tables = [
            'user_types' => ['code'],
            'users' => ['name', 'email', 'email_verified_at', 'password', 'user_type_id', 'is_active', 'remember_token'],
            'system_users' => ['custom_id', 'user_id', 'full_name', 'mobile', 'is_active'],
            'grades' => ['grade_name', 'is_active'],
            'class_categories' => ['category_name', 'code', 'is_active'],
            'banks' => ['bank_name'],
            'bank_branches' => ['bank_id', 'branch_name', 'branch_code'],
            'subjects' => ['subject_name', 'is_active'],
            'teachers' => ['custom_id', 'user_id', 'full_name', 'initials', 'email', 'mobile', 'nic', 'bday', 'gender', 'address1', 'bank_branch_id', 'is_active'],
            'student_classes' => ['class_name', 'class_type', 'medium', 'teacher_id', 'subject_id', 'grade_id', 'is_active', 'is_ongoing'],
            'class_category_fees' => ['student_class_id', 'class_category_id', 'fee', 'is_active'],
            'class_schedule_patterns' => ['student_class_id', 'class_category_fee_id', 'class_hall_id', 'start_date', 'end_date', 'start_time', 'end_time', 'class_day', 'is_active'],
            'class_schedules' => ['class_schedule_pattern_id', 'student_class_id', 'class_category_fee_id', 'class_hall_id', 'class_date', 'start_time', 'end_time', 'day_of_week', 'status', 'is_active', 'cancel_reason', 'cancelled_by', 'cancelled_at'],
            'students' => ['custom_id', 'temporary_qr_code', 'full_name', 'initial_name', 'guardian_mobile', 'img_url', 'grade_id', 'is_active', 'permanent_qr_active', 'student_disable'],
            'student_class_enrollments' => ['student_id', 'student_class_id', 'class_category_fee_id', 'custom_fee', 'custom_fee_reason', 'is_active', 'enrolled_at'],
            'payments' => ['student_id', 'student_class_enrollment_id', 'user_id', 'mark_method', 'amount', 'discount_amount', 'paid_at', 'payment_month', 'payment_method', 'status', 'receipt_number'],
            'student_attendances' => ['student_id', 'class_schedule_id', 'student_class_enrollment_id', 'attended_at', 'mark_method', 'marked_by'],
            'receipt_counters' => ['last_number'],
            'student_id_cards' => ['student_id', 'card_no', 'status', 'downloaded_at'],
        ];
        foreach ($tables as $name => $columns) {
            $s->create($name, function (Blueprint $t) use ($columns) {
                $t->id();
                foreach ($columns as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
                $t->softDeletes();
            });
        }

        $old = DB::connection('legacy');
        $now = '2026-06-01 10:00:00';
        $old->table('user_types')->insert([['id' => 1, 'code' => 'ADMIN'], ['id' => 2, 'code' => 'USER']]);
        $old->table('users')->insert(['id' => 1, 'name' => 'Owner', 'email' => 'owner@old.lk', 'password' => 'hash-1', 'user_type_id' => 1, 'is_active' => 1]);
        $old->table('users')->insert(['id' => 2, 'name' => 'Cashier', 'email' => 'cashier@old.lk', 'password' => 'hash-2', 'user_type_id' => 2, 'is_active' => 1]);
        $old->table('grades')->insert([['id' => 5, 'grade_name' => '10', 'is_active' => 1], ['id' => 6, 'grade_name' => '2028 A/L', 'is_active' => 1]]);
        $old->table('class_categories')->insert(['id' => 1, 'category_name' => 'Theory', 'code' => 'theory', 'is_active' => 1]);
        $old->table('banks')->insert(['id' => 4, 'bank_name' => 'Bank of Ceylon']);
        $old->table('bank_branches')->insert(['id' => 608, 'bank_id' => 4, 'branch_name' => 'Mirigama', 'branch_code' => '123']);
        $old->table('subjects')->insert(['id' => 3, 'subject_name' => 'Maths', 'is_active' => 1]);
        $old->table('teachers')->insert(['id' => 7, 'custom_id' => 'TE001', 'full_name' => 'T One', 'initials' => 'T', 'email' => 't1@old.lk', 'mobile' => '0770000000', 'nic' => '900000000V', 'bday' => '1990-01-01', 'gender' => 'male', 'address1' => 'Minipalasa', 'bank_branch_id' => 608, 'is_active' => 1]);
        $old->table('student_classes')->insert(['id' => 14, 'class_name' => 'Maths 10', 'class_type' => 'offline', 'medium' => 'Sinhala', 'teacher_id' => 7, 'subject_id' => 3, 'grade_id' => 5, 'is_active' => 1, 'is_ongoing' => 0]);
        $old->table('class_category_fees')->insert(['id' => 1, 'student_class_id' => 14, 'class_category_id' => 1, 'fee' => '1000.00', 'is_active' => 1]);
        $old->table('class_schedule_patterns')->insert([
            ['id' => 1, 'student_class_id' => 14, 'class_category_fee_id' => 1, 'start_date' => '2026-06-01', 'end_date' => '2026-12-31', 'start_time' => '08:00:00', 'end_time' => '10:00:00', 'class_day' => 'saturday', 'is_active' => 1],
            ['id' => 2, 'student_class_id' => 14, 'class_category_fee_id' => 1, 'start_date' => '2027-01-02', 'end_date' => '2027-12-31', 'start_time' => '08:00:00', 'end_time' => '10:00:00', 'class_day' => 'saturday', 'is_active' => 1],
        ]);
        $day = fn ($id, $pattern, $date, $status) => ['id' => $id, 'class_schedule_pattern_id' => $pattern, 'student_class_id' => 14, 'class_category_fee_id' => 1, 'class_date' => $date, 'start_time' => '08:00:00', 'end_time' => '10:00:00', 'day_of_week' => 'saturday', 'status' => $status, 'is_active' => 1];
        $old->table('class_schedules')->insert([
            $day(1, 1, '2026-11-21', 'ongoing'),     // held -> completed
            $day(2, 1, '2026-11-28', 'scheduled'),   // not held -> cancelled
            $day(3, 1, '2026-12-12', 'scheduled'),   // still to come
            $day(4, 2, '2027-01-02', 'scheduled'),   // 2027: left out
        ]);
        $old->table('students')->insert([
            ['id' => 1, 'custom_id' => 'SA10001', 'temporary_qr_code' => 'TMP001', 'full_name' => 'S One', 'initial_name' => 'S One', 'guardian_mobile' => '0700000001', 'img_url' => 'uploads/a.jpg', 'grade_id' => 5, 'is_active' => 1, 'permanent_qr_active' => 1, 'student_disable' => 0],
            ['id' => 2, 'custom_id' => 'SA28001', 'temporary_qr_code' => 'TMP002', 'full_name' => 'S Two', 'initial_name' => 'S Two', 'guardian_mobile' => '0700000002', 'img_url' => 'uploads/b.jpg', 'grade_id' => 6, 'is_active' => 1, 'permanent_qr_active' => 0, 'student_disable' => 0],
        ]);
        $old->table('student_class_enrollments')->insert([
            ['id' => 13, 'student_id' => 1, 'student_class_id' => 14, 'class_category_fee_id' => 1, 'custom_fee' => null, 'custom_fee_reason' => null, 'is_active' => 1, 'enrolled_at' => $now],
            ['id' => 20, 'student_id' => 2, 'student_class_id' => 14, 'class_category_fee_id' => 1, 'custom_fee' => '800.00', 'custom_fee_reason' => 'Sibling', 'is_active' => 1, 'enrolled_at' => $now],
        ]);
        $old->table('payments')->insert(['id' => 5, 'student_id' => 1, 'student_class_enrollment_id' => 13, 'user_id' => 2, 'mark_method' => 'manual_web', 'amount' => '1000.00', 'discount_amount' => '0', 'paid_at' => '2026-11-21 08:30:00', 'payment_month' => '2026-11-01', 'payment_method' => 'cash', 'status' => 'completed', 'receipt_number' => 'REC-000250']);
        $old->table('student_attendances')->insert(['id' => 9, 'student_id' => 1, 'class_schedule_id' => 1, 'student_class_enrollment_id' => 13, 'attended_at' => '2026-11-21 08:05:00', 'mark_method' => 'qr_mobile', 'marked_by' => 2]);
        $old->table('receipt_counters')->insert(['id' => 1, 'last_number' => 250]);
        $old->table('student_id_cards')->insert(['id' => 1, 'student_id' => 1, 'card_no' => 'C1', 'status' => 'downloaded', 'downloaded_at' => '2026-06-02 10:00:00']);
    }

    private function import(array $options = [])
    {
        return $this->artisan('nexora:import-nexora-v1', ['--today' => '2026-12-05'] + $options);
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->import(['--dry-run' => true])->expectsOutputToContain('All checks passed')->assertSuccessful();

        $this->assertSame(0, DB::table('students')->count());
        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_the_institute_comes_in_with_its_old_ids(): void
    {
        $this->import()->assertSuccessful();

        // same IDs, QR codes and receipt numbers; all in the one branch
        $student = DB::table('students')->find(1);
        $this->assertSame('SA10001', $student->custom_id);
        $this->assertSame($this->branch, (int) $student->branch_id);
        $this->assertSame('REC-000250', DB::table('payments')->where('id', 5)->value('receipt_number'));
        $this->assertSame(250, (int) DB::table('receipt_counters')->value('last_number'));

        // grades by name: "10" is the one already here, "2028 A/L" added
        $this->assertSame(DB::table('grades')->where('grade_name', '10')->value('id'), DB::table('students')->where('id', 1)->value('grade_id'));
        $this->assertTrue(DB::table('grades')->where('grade_name', '2028 A/L')->exists());

        // users: same password, the payment and attendance point to the new user id
        $cashier = DB::table('users')->where('email', 'cashier@old.lk')->first();
        $this->assertSame('hash-2', $cashier->password);
        $this->assertSame(DB::table('user_types')->where('code', 'USER')->value('id'), (int) $cashier->user_type_id);
        $this->assertSame($cashier->id, (int) DB::table('payments')->where('id', 5)->value('user_id'));
        $this->assertSame($cashier->id, (int) DB::table('student_attendances')->where('id', 9)->value('marked_by'));
        $this->assertTrue(DB::table('branch_users')->where('user_id', $cashier->id)->where('branch_id', $this->branch)->exists());

        // bank branch matched by bank + code (the ids differ)
        $this->assertSame(900, (int) DB::table('teachers')->where('id', 7)->value('bank_branch_id'));
        $this->assertTrue(DB::table('teacher_branches')->where('teacher_id', 7)->exists());

        // fee -> "Standard" option; own fee -> its own option
        $this->assertEquals(1000, DB::table('class_category_fee_options')->where('id', DB::table('student_class_enrollments')->where('id', 13)->value('class_category_fee_option_id'))->value('fee'));
        $this->assertEquals(800, DB::table('class_category_fee_options')->where('id', DB::table('student_class_enrollments')->where('id', 20)->value('class_category_fee_option_id'))->value('fee'));

        // class days: 2027 left out (and its timetable), past ones closed
        $this->assertSame([1, 2, 3], DB::table('class_schedules')->orderBy('id')->pluck('id')->all());
        $this->assertFalse(DB::table('class_schedule_patterns')->where('id', 2)->exists());
        $this->assertSame('completed', DB::table('class_schedules')->where('id', 1)->value('status'));
        $this->assertSame('cancelled', DB::table('class_schedules')->where('id', 2)->value('status'));
        $this->assertSame('scheduled', DB::table('class_schedules')->where('id', 3)->value('status'));

        // the old card download kept: a new card is a replacement; temporary card mode
        $this->assertSame(1, DB::table('student_id_card_downloads')->where('student_id', 1)->count());
        $this->assertSame(CardMode::TEMPORARY, CardMode::get());
    }

    public function test_only_into_a_new_system(): void
    {
        $this->import()->assertSuccessful();

        $this->import()->expectsOutputToContain('import only into a new system')->assertFailed();
        $this->assertSame(2, DB::table('students')->count());
    }
}
