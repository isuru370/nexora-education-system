<?php

namespace Tests\Feature\Web;

use App\Support\StudentDisplay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Student Display (/display): the student the cashier scans / pays in the
 * staff app or on the web shows on the cashier's own display only.
 */
class StudentDisplayTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->buildInstitute();
    }

    private function feed($user, int $seq = -1): array
    {
        return $this->actingAs($user)->getJson(route('student-display.feed', ['seq' => $seq]))->assertOk()->json();
    }

    public function test_the_page_opens_for_a_cashier_and_is_in_the_menu(): void
    {
        $this->actingAs($this->inst['cashier'])->get(route('student-display.index'))
            ->assertOk()->assertSee('Student Display')->assertSee(json_encode(route('student-display.feed')), false);

        $this->actingAs($this->inst['cashier'])->get(route('new-payment.index'))
            ->assertOk()->assertSee(route('student-display.index'), false);

    }

    public function test_the_page_works_on_old_tablets(): void
    {
        // Android 4.4 tablets have old Chrome: an ES5 script, and CSS without
        // inset, flex gap or variables (clamp / min always after a fallback).
        $html = $this->actingAs($this->inst['cashier'])->get(route('student-display.index'))->assertOk()->getContent();
        $js = substr($html, strpos($html, '<script>'), strpos($html, '</script>') - strpos($html, '<script>'));
        $css = substr($html, strpos($html, '<style>'), strpos($html, '</style>') - strpos($html, '<style>'));

        foreach (['/=>/', '/`/', '/\?\?/', '/\?\./', '/\basync\s/', '/\bawait\s/', '/\bfetch\(/', '/\bconst\s/', '/\blet\s/'] as $modern) {
            $this->assertDoesNotMatchRegularExpression($modern, $js, "modern JS: {$modern}");
        }
        foreach (['inset:', 'gap:', 'var(--'] as $modern) {
            $this->assertStringNotContainsString($modern, $css, "modern CSS: {$modern}");
        }
        $this->assertStringContainsString('XMLHttpRequest', $js);
    }

    public function test_an_app_scan_and_payment_show_on_the_cashiers_display_only(): void
    {
        $cashier = $this->inst['cashier'];

        // nothing yet
        $this->assertNull($this->feed($cashier)['card']);

        // app: scan a card on the payment screen
        Sanctum::actingAs($cashier);
        $this->postJson('/api/new-payment/read', ['code' => 'S1'])->assertOk();

        $data = $this->feed($cashier);
        $this->assertSame('scan', $data['card']['event']);
        $this->assertSame('A. Silva', $data['card']['student']['name']);
        $this->assertSame('S1', $data['card']['student']['code']);
        $this->assertSame('due', $data['card']['classes'][0]['fee']);
        // not paid months of the last 6 (October was paid)
        $this->assertContains(now()->format('M Y'), $data['card']['classes'][0]['due_months']);
        $this->assertNotContains('Oct 2026', $data['card']['classes'][0]['due_months']);
        $this->assertSame('Maths 10 CMB', $data['card']['due'][0]['class']);
        $this->assertArrayNotHasKey('guardian_mobile', $data['card']['student']);
        $this->assertStringNotContainsString('0771234567', json_encode($data));

        // the same number again: nothing new
        $this->assertNull($this->feed($cashier, $data['seq'])['card']);

        // the admin's display does not get the cashier's student
        $this->assertNull($this->feed($this->inst['admin'])['card']);

        // app: pay this month
        Sanctum::actingAs($cashier);
        $this->postJson('/api/new-payment/bulk-pay', ['payments' => [[
            'code' => 'S1', 'enrollment_id' => $this->inst['e1'], 'amount' => 2000, 'discount_amount' => 0,
            'payment_month' => now()->format('Y-m'), 'paid_at' => null, 'payment_method' => 'cash', 'mark_method' => 'qr_mobile', 'note' => null,
        ]]])->assertSuccessful();

        $paid = $this->feed($cashier, $data['seq']);
        $this->assertSame('payment', $paid['card']['event']);
        $this->assertNotContains(now()->format('M Y'), $paid['card']['classes'][0]['due_months']);
        $this->assertSame('paid', $paid['card']['classes'][0]['fee']);
        $this->assertCount(1, $paid['card']['paid_now']);
        $this->assertSame('2,000.00', $paid['card']['paid_now_total']);
        $this->assertSame(now()->format('F Y'), $paid['card']['paid_now'][0]['month']);
    }

    public function test_web_new_payment_read_shows_too_and_a_wrong_code_does_not(): void
    {
        $cashier = $this->inst['cashier'];

        $this->actingAs($cashier)->postJson(route('new-payment.read'), ['code' => 'NOPE']);
        $this->assertNull($this->feed($cashier)['card']);

        $this->actingAs($cashier)->postJson(route('new-payment.read'), ['code' => 'S2'])->assertOk();
        $this->assertSame('B. Perera', $this->feed($cashier)['card']['student']['name']);
    }

    public function test_a_free_card_is_not_shown_as_paid_or_due(): void
    {
        DB::table('student_class_enrollments')->where('id', $this->inst['e1'])->update(['is_free_card' => 1]);
        StudentDisplay::push($this->inst['cashier']->id, $this->inst['s1'], StudentDisplay::ATTENDANCE, 'Attendance marked.');

        $card = $this->feed($this->inst['cashier'])['card'];
        $this->assertNull($card['classes'][0]['fee']);
        $this->assertSame([], $card['classes'][0]['due_months']);
        $this->assertSame([], $card['due']);
        $this->assertStringNotContainsString('Free card', $this->actingAs($this->inst['cashier'])->get(route('student-display.index'))->getContent());
    }

    public function test_attendance_marked_today_and_an_old_student_is_not_shown(): void
    {
        $cashier = $this->inst['cashier'];

        DB::table('student_attendances')->insert([
            'branch_id' => $this->inst['b1'], 'student_id' => $this->inst['s1'], 'student_class_enrollment_id' => $this->inst['e1'],
            'class_schedule_id' => $this->inst['schedule'], 'attended_at' => now()->setTime(15, 5), 'mark_method' => 'qr_mobile',
        ]);
        StudentDisplay::push($cashier->id, $this->inst['s1'], StudentDisplay::ATTENDANCE, 'Attendance marked successfully.');

        $card = $this->feed($cashier)['card'];
        $this->assertSame('Attendance marked', $card['headline']);
        $this->assertSame('03:05 PM', $card['classes'][0]['attended_at']);

        StudentDisplay::push($cashier->id, $this->inst['s1'], StudentDisplay::ATTENDANCE, 'Attendance already marked.');
        $this->assertSame('Attendance already marked', $this->feed($cashier)['card']['headline']);

        // the tablet was off: a student from a minute ago is not shown
        $this->travel(StudentDisplay::SHOW_SECONDS + 5)->seconds();
        $this->assertNull($this->feed($cashier)['card']);
    }
}
