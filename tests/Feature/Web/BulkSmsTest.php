<?php

namespace Tests\Feature\Web;

use App\Jobs\SendBulkSmsPart;
use App\Models\BulkSms;
use App\Support\Features;
use App\Support\SmsText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/** Administration > Bulk SMS (feature bulk_sms, Admin only) */
class BulkSmsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->buildInstitute();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        config(['services.sms' => [
            'provider' => 'chatbiz', 'base_url' => 'https://sms.test/api', 'user_id' => 'u1',
            'api_key' => 'k1', 'sender_id' => 'MINIPALASA', 'price' => 0.70,
        ]]);

        // S1 and S2 share a guardian number (0771234567); S3 has another one
        DB::table('students')->where('id', $this->inst['s3'])->update(['guardian_mobile' => '0712223334']);
    }

    private function on(): void
    {
        Features::set('bulk_sms', true);
    }

    public function test_only_with_the_feature_and_only_for_admins(): void
    {
        $this->actingAs($this->inst['admin'])->get(route('bulk-sms.index'))->assertNotFound();

        $this->on();
        $this->actingAs($this->inst['cashier'])->get(route('bulk-sms.index'))->assertForbidden();

        $this->actingAs($this->inst['admin'])->get(route('bulk-sms.index'))
            ->assertOk()->assertSee('Who gets the SMS')->assertSee('Grade 10')->assertDontSee('0771234567');
        $this->actingAs($this->inst['admin'])->get(route('admin.setting.index'))->assertSee(route('bulk-sms.index'), false);
    }

    public function test_sms_count_english_and_sinhala(): void
    {
        $this->assertSame(['unicode' => false, 'length' => 160, 'parts' => 1, 'per_sms' => 160], SmsText::measure(str_repeat('a', 160)));
        $this->assertSame(2, SmsText::measure(str_repeat('a', 161))['parts']);
        $this->assertSame(3, SmsText::measure(str_repeat('a', 307))['parts']);

        $si = SmsText::measure(str_repeat('අ', 70));
        $this->assertTrue($si['unicode']);
        $this->assertSame([70, 1], [$si['length'], $si['parts']]);
        $this->assertSame(2, SmsText::measure(str_repeat('අ', 71))['parts']);
        $this->assertSame(3, SmsText::measure(str_repeat('අ', 135))['parts']);

        // one Sinhala letter makes the whole message Unicode
        $this->assertSame(2, SmsText::measure(str_repeat('a', 100) . ' අ')['parts']);
    }

    public function test_preview_counts_people_numbers_and_cost(): void
    {
        $this->on();
        $admin = $this->inst['admin'];

        // all active: 3 students, 2 numbers (S1 and S2 share one)
        $all = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'all', 'status' => 'active', 'message' => 'Hello'])->json();
        $this->assertSame([3, 2, 1, 0], [$all['students'], $all['recipients'], $all['same_number'], $all['no_number']]);
        $this->assertSame(1, $all['parts']);
        $this->assertEquals(1.40, $all['cost']);

        // Sinhala, 2 SMS each: 2 x 2 x 0.70
        $si = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'all', 'message' => str_repeat('අ', 80)])->json();
        $this->assertTrue($si['unicode']);
        $this->assertSame([2, 4], [$si['parts'], $si['sms_count']]);
        $this->assertEquals(2.80, $si['cost']);

        // inactive only
        DB::table('students')->where('id', $this->inst['s3'])->update(['is_active' => 0]);
        $inactive = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'all', 'status' => 'inactive', 'message' => 'x'])->json();
        $this->assertSame([1, 1], [$inactive['students'], $inactive['recipients']]);
        $both = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'all', 'status' => 'all', 'message' => 'x'])->json();
        $this->assertSame(3, $both['students']);

        // a student with no / a wrong number
        DB::table('students')->where('id', $this->inst['s2'])->update(['guardian_mobile' => '123']);
        $wrong = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'all', 'status' => 'all', 'message' => 'x'])->json();
        $this->assertSame([1, 2], [$wrong['no_number'], $wrong['recipients']]);
    }

    public function test_grade_and_teacher_wise(): void
    {
        $this->on();
        $admin = $this->inst['admin'];
        $grade = DB::table('students')->where('id', $this->inst['s1'])->value('grade_id');
        $other = DB::table('grades')->insertGetId(['grade_name' => '2027 A/L']);
        DB::table('students')->where('id', $this->inst['s3'])->update(['grade_id' => $other]);

        $g = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'grades', 'ids' => [$other], 'message' => 'x'])->json();
        $this->assertSame([1, 1], [$g['students'], $g['recipients']]);
        $g2 = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'grades', 'ids' => [$grade, $other], 'message' => 'x'])->json();
        $this->assertSame(3, $g2['students']);
        $none = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'grades', 'ids' => [], 'message' => 'x'])->json();
        $this->assertSame(0, $none['students']);

        // teacher: students enrolled in the teacher's classes now
        $teacher = DB::table('student_classes')->where('id', DB::table('student_class_enrollments')->where('id', $this->inst['e1'])->value('student_class_id'))->value('teacher_id');
        $t = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'teachers', 'ids' => [$teacher], 'message' => 'x'])->json();
        $this->assertSame(3, $t['students']);

        DB::table('student_class_enrollments')->where('id', $this->inst['e3'])->update(['is_active' => 0]);
        $t2 = $this->actingAs($admin)->postJson(route('bulk-sms.preview'), ['who' => 'teachers', 'ids' => [$teacher], 'message' => 'x'])->json();
        $this->assertSame(2, $t2['students']);
    }

    public function test_send_queues_parts_and_keeps_the_history(): void
    {
        $this->on();
        Bus::fake();

        $this->actingAs($this->inst['admin'])->post(route('bulk-sms.send'), [
            'who' => 'all', 'status' => 'active', 'message' => "ආදරණීය දෙමාපියනි,\nහෙට පන්ති නැත.", 'expected_recipients' => 2,
        ])->assertRedirect(route('bulk-sms.index'))->assertSessionHas('success');

        $row = BulkSms::query()->firstOrFail();
        $this->assertSame([2, 3, 1, 2], [$row->recipients, $row->students, $row->parts, $row->sms_count]);
        $this->assertTrue($row->is_unicode);
        $this->assertEquals(1.40, (float) $row->cost);
        $this->assertSame('All students (Active)', $row->audience_label);
        $this->assertStringContainsString('හෙට පන්ති නැත', $row->message);

        Bus::assertDispatched(SendBulkSmsPart::class, fn ($job) => $job->bulkSmsId === $row->id
            && $job->numbers === ['94771234567', '94712223334']);

        // the counts changed after the admin looked: not sent
        $this->actingAs($this->inst['admin'])->post(route('bulk-sms.send'), [
            'who' => 'all', 'status' => 'active', 'message' => 'Hi', 'expected_recipients' => 5,
        ])->assertSessionHas('error');
        $this->assertSame(1, BulkSms::query()->count());

        $this->actingAs($this->inst['admin'])->get(route('bulk-sms.index'))->assertSee('හෙට පන්ති නැත')->assertSee('Rs. 1.40');
    }

    private function excel(array $rows, string $name = 'people.xlsx'): \Illuminate\Http\UploadedFile
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'bs') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        return new \Illuminate\Http\UploadedFile($path, $name, null, null, true);
    }

    public function test_an_excel_file_of_people_not_in_the_system(): void
    {
        $this->on();
        Bus::fake();
        $admin = $this->inst['admin'];

        // like Minipalasa.xlsx: Name, Contact Number (a number cell loses its 0),
        // empty rows, one wrong, one twice, one a student's guardian too
        $file = fn () => $this->excel([
            ['Name', 'Contact Number'],
            ['K. Perera', 771112223],
            ['N. Silva', '076-555 1234'],
            [null, null],
            ['A. Fernando', '0771112223'],
            ['Bad Row', '123'],
            ['Guardian too', '0771234567'],
        ], 'Minipalasa.xlsx');

        // the file only
        $only = $this->actingAs($admin)->post(route('bulk-sms.preview'), [
            'use_students' => 0, 'use_file' => 1, 'numbers_file' => $file(), 'message' => 'Hi',
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame(['rows' => 4, 'unique' => 3, 'invalid' => 1], array_intersect_key($only['file'], array_flip(['rows', 'unique', 'invalid'])));
        $this->assertSame([0, 3], [$only['students'], $only['recipients']]);

        // students + file: 2 student numbers + 3 file numbers, 1 in both = 4
        $both = $this->actingAs($admin)->post(route('bulk-sms.preview'), [
            'use_students' => 1, 'who' => 'all', 'status' => 'active', 'use_file' => 1, 'numbers_file' => $file(), 'message' => 'Hi',
        ], ['Accept' => 'application/json'])->json();
        $this->assertSame([2, 3, 1, 4], [$both['student_numbers'], $both['file']['unique'], $both['in_both'], $both['recipients']]);
        $this->assertEquals(2.80, $both['cost']);

        // no file chosen / not a spreadsheet
        $this->actingAs($admin)->post(route('bulk-sms.preview'), ['use_students' => 0, 'use_file' => 1, 'message' => 'x'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJson(['file_error' => 'Choose the Excel / CSV file.']);

        // send: one SMS per number; the numbers are not saved
        $this->actingAs($admin)->post(route('bulk-sms.send'), [
            'use_students' => 1, 'who' => 'all', 'status' => 'active', 'use_file' => 1, 'numbers_file' => $file(),
            'message' => 'Hi', 'expected_recipients' => 4,
        ])->assertRedirect(route('bulk-sms.index'))->assertSessionHas('success');

        $row = BulkSms::query()->firstOrFail();
        $this->assertSame(4, $row->recipients);
        $this->assertSame('All students (Active) + Minipalasa.xlsx (3)', $row->audience_label);
        $this->assertSame(['name' => 'Minipalasa.xlsx', 'numbers' => 3], $row->audience['file']);
        $this->assertStringNotContainsString('94761234', json_encode($row->toArray()));
        Bus::assertDispatched(SendBulkSmsPart::class, fn ($job) => count($job->numbers) === 4
            && in_array('94771112223', $job->numbers, true) && in_array('94765551234', $job->numbers, true));
    }

    public function test_a_csv_file_works_too(): void
    {
        $this->on();
        $path = tempnam(sys_get_temp_dir(), 'bs') . '.csv';
        file_put_contents($path, "Name,Number\nA,0712345678\nB,94723456789\n");

        $r = $this->actingAs($this->inst['admin'])->post(route('bulk-sms.preview'), [
            'use_students' => 0, 'use_file' => 1, 'message' => 'x',
            'numbers_file' => new \Illuminate\Http\UploadedFile($path, 'list.csv', 'text/csv', null, true),
        ], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame(2, $r['recipients']);
    }

    public function test_a_part_sends_the_text_as_typed_and_counts(): void
    {
        $this->on();
        Http::fake(['sms.test/*' => Http::response(['status_code' => 204, 'msg_id' => 'm1'])]);

        $row = BulkSms::create([
            'user_id' => $this->inst['admin']->id, 'message' => 'හෙට පන්ති නැත.', 'audience' => ['who' => 'all'],
            'audience_label' => 'All students (Active)', 'students' => 3, 'recipients' => 3, 'is_unicode' => true,
            'parts' => 1, 'sms_count' => 3, 'price' => 0.70, 'cost' => 2.10, 'status' => BulkSms::SENDING,
        ]);

        (new SendBulkSmsPart($row->id, ['94771234567', '94712223334']))->handle(app(\App\Services\SmsService::class));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/bulk') && $r['message'] === 'හෙට පන්ති නැත.'
            && $r['recipient_contact_no'] === '94771234567,94712223334');
        $this->assertSame([BulkSms::SENDING, 2], [$row->fresh()->status, $row->fresh()->sent]);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['sms.test/*' => Http::response(['status_code' => 202])]);
        (new SendBulkSmsPart($row->id, ['94770000000']))->handle(app(\App\Services\SmsService::class));

        $row->refresh();
        $this->assertSame([BulkSms::PARTIAL, 2, 1], [$row->status, $row->sent, $row->failed]);
        $this->assertSame('Invalid API key.', $row->last_error);
    }

    public function test_test_sms_and_other_sms_stay_english(): void
    {
        $this->on();
        Http::fake(['sms.test/*' => Http::response(['status_code' => 204])]);

        $this->actingAs($this->inst['admin'])->postJson(route('bulk-sms.test'), ['number' => '0771112223', 'message' => 'පරීක්ෂණය test'])
            ->assertOk()->assertJson(['ok' => true]);
        Http::assertSent(fn ($r) => $r['message'] === 'පරීක්ෂණය test' && $r['recipient_contact_no'] === '94771112223');

        $this->actingAs($this->inst['admin'])->postJson(route('bulk-sms.test'), ['number' => '12', 'message' => 'x'])->assertStatus(422);

        // payment / attendance SMS: still English only
        (new \App\Services\SmsService())->sendSms('0771112223', 'Paid පරීක්ෂණය');
        Http::assertSent(fn ($r) => $r['message'] === 'Paid');
    }
}
