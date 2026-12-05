<?php

namespace Tests\Feature\Staff;

use App\Models\CourseSession;
use App\Models\Student;
use App\Services\Course\CourseEnrollmentService;
use App\Services\Course\CoursePaymentService;
use App\Services\Course\CourseSessionService;
use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCourse;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Staff app offline: course attendance, course payments and enrolling in a
 * course. "Diploma in IT" (Sat / Sun 08:00-12:00, 12,000 in installments or
 * 10,000 at once). Today = Sat 7 Nov 2026; S1 is in the course, S2 is not.
 */
class OfflineCourseTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;
    use BuildsCourse;

    private CourseSession $today;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['status' => true])]);
        Carbon::setTestNow('2026-11-07 07:30:00');
        $this->buildInstitute();
        Features::set('courses', true);
        $this->buildCourse();

        app(CourseEnrollmentService::class)->enroll($this->inst['course'], Student::findOrFail($this->inst['s1']), 'installment');
        $this->today = CourseSession::query()->whereDate('session_date', '2026-11-07')->firstOrFail();

        Sanctum::actingAs($this->inst['cashier']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sync(array $items)
    {
        return $this->postJson('/api/offline/sync', ['device_id' => 'phone-A3F2', 'items' => $items]);
    }

    private function item(string $type, string $at, array $fields): array
    {
        return ['local_uuid' => (string) Str::uuid(), 'type' => $type, 'happened_at' => $at, 'mark_method' => 'qr_mobile'] + $fields;
    }

    public function test_pack_has_todays_course_days_enrollments_and_fees_without_phone_numbers(): void
    {
        $pack = $this->getJson('/api/offline/pack')->assertOk()->json('data');

        $courses = $pack['courses'];
        $this->assertSame('Diploma in IT', $courses['courses'][0]['name']);
        $this->assertSame(1, $courses['courses'][0]['students_count']);

        $this->assertCount(1, $courses['sessions']);
        $this->assertSame($this->today->id, $courses['sessions'][0]['id']);
        $this->assertTrue($courses['sessions'][0]['can_mark']);
        $this->assertSame([], $courses['sessions'][0]['marked_student_ids']);

        $enrollment = $courses['enrollments'][0];
        $this->assertSame($this->inst['s1'], $enrollment['student_id']);
        $this->assertEquals(12000, $enrollment['fees']['balance']);
        $this->assertNotEmpty($enrollment['fees']['installments']);

        // the students' codes are on the phone, no phone numbers
        $this->assertContains($this->inst['s1'], array_column($pack['students'], 'id'));
        $this->assertStringNotContainsString('guardian_mobile', json_encode($pack));
    }

    public function test_no_courses_in_the_pack_without_the_feature(): void
    {
        Features::set('courses', false);

        $this->assertNull($this->getJson('/api/offline/pack')->assertOk()->json('data.courses'));
    }

    public function test_enroll_pay_and_mark_offline_then_sync_in_the_evening(): void
    {
        $enroll = $this->item('course_enrollment', '2026-11-07T08:10:00+05:30', [
            'student_id' => $this->inst['s2'], 'course_id' => $this->inst['course']->id, 'payment_plan' => 'installment',
        ]);
        $items = [
            $enroll,
            $this->item('course_payment', '2026-11-07T08:12:00+05:30', [
                'student_id' => $this->inst['s2'], 'course_enrollment_ref' => $enroll['local_uuid'], 'amount' => 2000, 'receipt_number' => 'OF-A3F2-0021',
            ]),
            $this->item('course_attendance', '2026-11-07T08:15:00+05:30', [
                'student_id' => $this->inst['s2'], 'course_session_id' => $this->today->id,
            ]),
            $this->item('course_attendance', '2026-11-07T08:16:00+05:30', [
                'student_id' => $this->inst['s1'], 'course_session_id' => $this->today->id,
            ]),
        ];

        // the day ended with nobody marked online: closed as "cancelled"
        Carbon::setTestNow('2026-11-07 21:00:00');
        app(CourseSessionService::class)->closeFinished();
        $this->assertSame('cancelled', $this->today->fresh()->status);

        $response = $this->sync($items)->assertOk();
        $this->assertSame(['synced', 'synced', 'synced', 'synced'], array_column($response->json('results'), 'status'));

        // the day was held after all
        $this->assertSame('completed', $this->today->fresh()->status);

        $enrollment = DB::table('course_enrollments')->where('student_id', $this->inst['s2'])->first();
        $this->assertSame('active', $enrollment->status);

        // a normal receipt number, the phone's number kept, the phone's time
        $payment = DB::table('course_payments')->where('course_enrollment_id', $enrollment->id)->first();
        $this->assertMatchesRegularExpression('/^REC-\d{6}$/', $payment->receipt_number);
        $this->assertSame('OF-A3F2-0021', $payment->offline_receipt_number);
        $this->assertSame('2026-11-07 08:12:00', Carbon::parse($payment->paid_at)->format('Y-m-d H:i:s'));
        $this->assertSame($payment->receipt_number, $response->json('results.1.receipt_number'));
        $this->assertSame('OF-A3F2-0021', $response->json('results.1.offline_receipt_number'));
        // teachers' shares made with the payment
        $this->assertSame(3, DB::table('course_payment_splits')->where('course_payment_id', $payment->id)->count());

        $attendance = DB::table('course_attendances')->where('student_id', $this->inst['s2'])->first();
        $this->assertSame('2026-11-07 08:15:00', Carbon::parse($attendance->attended_at)->format('Y-m-d H:i:s'));
        $this->assertSame(2, DB::table('course_attendances')->where('course_session_id', $this->today->id)->count());

        // the phone did not get the answer and sends it all again: nothing twice
        $again = $this->sync($items)->assertOk();
        $this->assertSame(['synced', 'synced', 'synced', 'synced'], array_column($again->json('results'), 'status'));
        $this->assertSame(1, DB::table('course_payments')->count());
        $this->assertSame(2, DB::table('course_attendances')->count());
        $this->assertSame(2, DB::table('course_enrollments')->count());

        // found in the receipt list by either number
        $this->actingAs($this->inst['admin']);
        $this->get('/receipts?receipt_number=OF-A3F2-0021&from_date=2026-11-01&to_date=2026-11-30')->assertOk()
            ->assertSee($payment->receipt_number)->assertSee('OF-A3F2-0021');
    }

    public function test_more_than_the_balance_paid_meanwhile_is_a_conflict(): void
    {
        $enrollment = DB::table('course_enrollments')->where('student_id', $this->inst['s1'])->value('id');

        // 11,000 paid online meanwhile: 1,000 left
        Sanctum::actingAs($this->inst['cashier']);
        app(CoursePaymentService::class)->pay(\App\Models\CourseEnrollment::findOrFail($enrollment), 11000, 'cash', 'manual_web', $this->inst['cashier']->id);

        $response = $this->sync([$this->item('course_payment', '2026-11-07T07:20:00+05:30', [
            'student_id' => $this->inst['s1'], 'course_enrollment_id' => $enrollment, 'amount' => 3000, 'receipt_number' => 'OF-A3F2-0022',
        ])])->assertOk();

        $this->assertSame('conflict', $response->json('results.0.status'));
        $this->assertSame(1, DB::table('course_payments')->count());
    }

    public function test_a_student_not_in_the_course_is_refused(): void
    {
        $response = $this->sync([$this->item('course_attendance', '2026-11-07T07:20:00+05:30', [
            'student_id' => $this->inst['s2'], 'course_session_id' => $this->today->id,
        ])])->assertOk();

        $this->assertSame('failed', $response->json('results.0.status'));
        $this->assertStringContainsString('not enrolled', $response->json('results.0.message'));
    }
}
