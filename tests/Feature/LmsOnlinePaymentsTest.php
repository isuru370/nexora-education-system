<?php

namespace Tests\Feature;

use App\Support\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Online Payments (LMS): the month's online money, read live from the
 * institute's NexoraLMS and shown on its own. Physical payments and
 * salaries never change. Feature "lms", Admins only.
 */
class LmsOnlinePaymentsTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    private const KEY = 'test-lms-key-0123456789';

    private const URL = 'https://savidya.nexoralms.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildInstitute();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-20 10:00'));
        config(['services.nexora.lms_key' => self::KEY, 'services.nexora.lms_url' => self::URL]);
        Cache::flush();
    }

    /** What the LMS answers for a month (as GET /api/nexora/month does). */
    private function lmsMonth(string $month = '2026-12'): array
    {
        return [
            'site' => 'Savidya Online', 'month' => $month, 'month_label' => 'December 2026',
            'income' => ['class_fees' => 5000, 'admission' => 1000, 'extras' => 0, 'other' => 500],
            'other_by_type' => [['name' => 'ID card', 'amount' => 500]],
            'total_income' => 6500, 'teacher_shares' => 3000, 'institute_income' => 3500,
            'total_expenses' => 800, 'profit' => 2700,
            'teachers' => [['name' => 'Ruwan Silva', 'nexora_teacher_id' => 1, 'classes' => 1, 'collected' => 5000, 'share' => 3000, 'paid' => false, 'paid_on' => null]],
            'classes' => [['title' => 'Online Chemistry', 'teacher' => 'Ruwan Silva', 'fees' => 5000, 'extras' => 0, 'teacher_pct' => [60], 'teacher_share' => 3000, 'institute_share' => 2000]],
            'expenses' => [['name' => 'Ads', 'amount' => 800, 'count' => 1]],
            'receipts' => [
                ['receipt_no' => 'REC-00007', 'issued_at' => '2026-12-05 10:00', 'student_code' => 'ST-0001', 'student' => 'Amaya Perera', 'for' => 'Online Chemistry · December 2026', 'method' => 'bank', 'amount' => 2500],
                ['receipt_no' => 'REC-00008', 'issued_at' => '2026-12-06 11:00', 'student_code' => 'ST-0002', 'student' => 'Nethmi Silva', 'for' => 'Online Chemistry · December 2026 + Admission fee', 'method' => 'cash', 'amount' => 4000],
            ],
        ];
    }

    /** TestCase fakes every request with an empty answer first; start clean. */
    private function freshHttp(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
    }

    private function fakeDown(): void
    {
        $this->freshHttp();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));
    }

    private function fakeLms(int $status = 200): void
    {
        $this->freshHttp();
        Http::fake([self::URL . '/api/nexora/month*' => fn ($request) => Http::response(
            $status === 200 ? $this->lmsMonth($request['month'] ?? '2026-12') : [], $status
        )]);
    }

    private function admin()
    {
        return \App\Models\User::query()->where('name', 'Admin')->firstOrFail();
    }

    public function test_it_is_off_until_the_feature_is_on_and_admins_only(): void
    {
        $this->fakeLms();
        $this->actingAs($this->admin())->get('/lms/online-payments')->assertNotFound();

        Features::set('lms', true);
        $this->actingAs($this->admin())->get('/lms/online-payments')->assertOk();
        $this->actingAs(\App\Models\User::query()->where('name', 'Cashier')->first())->get('/lms/online-payments')->assertForbidden();
        $this->actingAs($this->makeRoleUser('BRANCH_ADMIN', $this->inst['b1']))->get('/lms/online-payments')->assertForbidden();
    }

    public function test_the_page_shows_the_months_online_money_with_student_names(): void
    {
        Features::set('lms', true);
        $this->fakeLms();

        $this->actingAs($this->admin())->get('/lms/online-payments?month=2026-12')->assertOk()
            ->assertSee('December 2026')
            ->assertSee('Rs. 6,500.00')   // collected online
            ->assertSee('Rs. 3,500.00')   // institute income
            ->assertSee('Rs. 2,700.00')   // profit
            ->assertSee('Ruwan Silva')
            ->assertSee('Not yet')
            ->assertSee('Online Chemistry')
            ->assertSee('REC-00008')
            ->assertSee('Nethmi Silva')
            ->assertSee('ST-0002');

        Http::assertSent(fn ($r) => $r->hasHeader('X-Lms-Key', self::KEY)
            && str_starts_with($r->url(), self::URL . '/api/nexora/month')
            && $r['month'] === '2026-12');

        $this->actingAs($this->admin())->get(route('dashboard'))->assertSee('Online Payments (LMS)');
    }

    public function test_a_wrong_key_or_an_offline_lms_shows_a_clear_message(): void
    {
        Features::set('lms', true);

        $this->fakeLms(404);
        $this->actingAs($this->admin())->get('/lms/online-payments')->assertOk()->assertSee('did not accept the key');

        Cache::flush();
        $this->fakeDown();
        $this->actingAs($this->admin())->get('/lms/online-payments')->assertOk()->assertSee('Could not reach the LMS');

        config(['services.nexora.lms_key' => '']);
        $this->actingAs($this->admin())->get('/lms/online-payments')->assertOk()->assertSee('not connected');
    }

    public function test_answers_are_cached_and_refresh_reads_again(): void
    {
        Features::set('lms', true);
        $this->fakeLms();

        $this->actingAs($this->admin())->get('/lms/online-payments?month=2026-12')->assertOk();
        $this->actingAs($this->admin())->get('/lms/online-payments?month=2026-12')->assertOk();
        Http::assertSentCount(1);

        $this->actingAs($this->admin())->get('/lms/online-payments?month=2026-12&refresh=1')->assertOk();
        Http::assertSentCount(2);
    }

    public function test_a_bad_or_future_month_is_this_month(): void
    {
        Features::set('lms', true);
        $this->fakeLms();

        $this->actingAs($this->admin())->get('/lms/online-payments?month=2027-05')->assertOk()->assertSee('December 2026');
        $this->actingAs($this->admin())->get('/lms/online-payments?month=x')->assertOk()->assertSee('December 2026');
    }

    public function test_dashboard_and_institute_income_show_physical_plus_online(): void
    {
        Features::set('lms', true);
        $this->fakeLms();
        DB::table('payments')->insert([
            'branch_id' => $this->inst['b1'], 'student_id' => $this->inst['s1'], 'student_class_enrollment_id' => $this->inst['e1'],
            'user_id' => $this->inst['cashier']->id, 'amount' => 2000, 'paid_at' => '2026-12-05 09:00:00', 'payment_month' => '2026-12-01',
            'payment_method' => 'cash', 'status' => 'completed', 'receipt_number' => 'RX1',
        ]);

        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertSee('Physical + Online')
            ->assertSee('Rs. 8,500.00')    // 2,000 physical + 6,500 online
            ->assertSee('Online Rs. 6,500.00');

        $page = $this->actingAs($this->admin())->get(route('reports.institute-income.index', ['from' => '2026-12-01', 'to' => '2026-12-20']))->assertOk()
            ->assertSee('Physical + Online')
            ->assertSee('Online (LMS)');
        $page->assertSee('Rs. 3,500.00');  // online institute income
        $page->assertSee('Rs. 2,700.00');  // online profit

        // One branch only: the online column is for the whole institute, so it is left out.
        $this->actingAs($this->admin())->get(route('reports.institute-income.index', ['from' => '2026-12-01', 'to' => '2026-12-20', 'branch_id' => $this->inst['b1']]))
            ->assertOk()->assertDontSee('Physical + Online');
    }

    public function test_feature_off_changes_nothing_on_the_dashboard_and_income_page(): void
    {
        $this->fakeLms();

        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->assertDontSee('Physical + Online')->assertDontSee('Online Payments (LMS)');
        $this->actingAs($this->admin())->get(route('reports.institute-income.index'))->assertOk()->assertDontSee('Physical + Online');
        Http::assertNothingSent();
    }

    public function test_the_lms_being_down_never_breaks_the_dashboard(): void
    {
        Features::set('lms', true);
        $this->fakeDown();

        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->assertSee('the LMS could not be reached');
        $this->actingAs($this->admin())->get(route('reports.institute-income.index'))->assertOk()->assertSee('Could not read the online numbers');
    }
}
