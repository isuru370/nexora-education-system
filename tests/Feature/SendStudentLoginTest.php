<?php

namespace Tests\Feature;

use App\Models\StudentPortalLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Student page > "Send login details": new password, registered in the
 * Parent Hub, SMS to the guardian.
 */
class SendStudentLoginTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private int $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();
        config([
            'app.url' => 'https://savidyaedu.nexorait.lk',
            'services.parent_hub.url' => 'https://hub.test/api/v1',
            'services.parent_hub.secret' => 'shared-secret',
            'services.parent_hub.app_link' => null,
            'services.sms_system.api_key' => 'sys-key',
        ]);
        $this->student = DB::table('students')->insertGetId([
            'custom_id' => 'CS0181', 'branch_id' => $this->inst['b1'], 'initial_name' => 'K. Perera', 'full_name' => 'Kasun Perera',
            'guardian_mobile' => '0771234567', 'grade_id' => DB::table('grades')->value('id'), 'img_url' => '',
            'permanent_qr_active' => 1, 'is_active' => 1,
        ]);
        Http::swap(new \Illuminate\Http\Client\Factory());   // TestCase fakes every request
    }

    public function test_makes_the_login_registers_in_the_hub_and_sends_the_sms(): void
    {
        // ChatBiz: status_code 204 = sent
        Http::fake(['hub.test/*' => Http::response(['success' => true]), '*' => Http::response(['status_code' => 204, 'msg_id' => 'm1'])]);

        $this->actingAs($this->inst['admin'])->post(route('students.send-login', $this->student))
            ->assertSessionHas('success');

        $login = StudentPortalLogin::where('student_id', $this->student)->firstOrFail();
        $this->assertSame('CS0181', $login->username);

        $sms = null;
        Http::assertSent(function (Request $r) use (&$sms) {
            if (!str_contains($r->url(), 'hub.test')) {
                $sms = json_encode($r->data());
            }

            return str_contains($r->url(), 'register-student') && $r['api_url'] === 'https://savidyaedu.nexorait.lk';
        });

        // the password in the SMS is the one saved (hashed)
        $this->assertNotNull($sms);
        preg_match('/Password: ([A-Z0-9]{8})/', stripcslashes($sms), $m);
        $this->assertNotEmpty($m[1] ?? null, 'password in the SMS');
        $this->assertTrue(Hash::check($m[1], $login->password));
        $this->assertStringNotContainsString('internaltest', $sms);
        $this->assertDatabaseHas('activity_logs', ['action' => 'login_details_sent', 'record_id' => $this->student]);
    }

    public function test_hub_down_changes_nothing(): void
    {
        Http::fake(['hub.test/*' => Http::response('down', 500), '*' => Http::response(['status' => 'success'])]);

        $this->actingAs($this->inst['admin'])->post(route('students.send-login', $this->student))
            ->assertSessionHas('error');

        $this->assertFalse(StudentPortalLogin::where('student_id', $this->student)->exists());
    }

    public function test_needs_a_guardian_mobile_and_cashier_cannot(): void
    {
        DB::table('students')->where('id', $this->student)->update(['guardian_mobile' => '']);
        Http::fake();

        $this->actingAs($this->inst['admin'])->post(route('students.send-login', $this->student))
            ->assertSessionHas('error');
        $this->actingAs($this->inst['cashier'])->post(route('students.send-login', $this->student))
            ->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_button_is_on_the_student_page(): void
    {
        $this->actingAs($this->inst['admin'])->get(route('students.show', $this->student))
            ->assertOk()->assertSee('Send login details');
    }
}
