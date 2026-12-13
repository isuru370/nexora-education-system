<?php

namespace Tests\Feature\Web;

use App\Mail\MonitorSitesMail;
use App\Mail\SystemHealthMail;
use App\Services\System\MonitorSites;
use App\Services\System\SystemHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * edu.nexorait.lk/nexora-monitor: every institute on one page / one email,
 * behind its own password (the demo Super Admin login is public).
 */
class NexoraMonitorTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->buildInstitute();
        // a fresh fake per test (TestCase fakes every request with an empty 200)
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        config([
            'services.nexora.monitor_key' => 'k-123',
            'services.nexora.monitor_password' => 'watch-it',
            'services.nexora.monitor_sites' => 'Success Academy=https://success.test, Sigma=https://sigma.test/',
            'services.nexora.monitor_email' => 'monitor@nexorait.lk',
        ]);
    }

    protected function health(string $status = 'ok', array $checks = []): array
    {
        return [
            'institute' => 'X',
            'status' => $status,
            'checked_at' => '09 Dec 2026, 08:00 AM',
            'checks' => $checks ?: [['key' => 'backup', 'label' => 'Database backup (Google Drive)', 'status' => 'ok', 'value' => 'OK (09 Dec, 02:16 AM)', 'detail' => null]],
            'today' => ['date' => '09 Dec 2026', 'payments' => 12, 'collected' => 24000, 'attendance' => 80, 'new_students' => 1],
            'yesterday' => ['date' => '08 Dec 2026', 'payments' => 30, 'collected' => 60000, 'attendance' => 150, 'new_students' => 2],
            'sizes' => ['database' => '40 MB', 'files' => '300 MB', 'students' => 900],
        ];
    }

    public function test_the_institute_api_needs_the_key(): void
    {
        $this->getJson('/api/system-health')->assertNotFound();
        $this->getJson('/api/system-health', ['X-Monitor-Key' => 'wrong'])->assertNotFound();

        $this->getJson('/api/system-health', ['X-Monitor-Key' => 'k-123'])->assertOk()
            ->assertJsonStructure(['institute', 'status', 'checks', 'backups', 'today']);

        config(['services.nexora.monitor_key' => '']);
        $this->getJson('/api/system-health', ['X-Monitor-Key' => ''])->assertNotFound();
    }

    public function test_the_page_has_its_own_password_not_the_demo_login(): void
    {
        Http::fake(['*' => Http::response($this->health())]);

        // even the (public) demo Super Admin sees only the password form
        $this->actingAs($this->inst['admin'])->get(route('nexora-monitor.index'))
            ->assertOk()->assertSee('Monitor password')->assertDontSee('Success Academy');

        $this->post(route('nexora-monitor.login'), ['password' => 'nope'])->assertSessionHasErrors('password');
        $this->post(route('nexora-monitor.send'))->assertForbidden();

        $this->post(route('nexora-monitor.login'), ['password' => 'watch-it'])->assertRedirect(route('nexora-monitor.index'));
        $this->get(route('nexora-monitor.index'))->assertOk()->assertSee('Success Academy')->assertSee('Sigma')
            ->assertSee('Rs. 24,000.00')->assertHeader('X-Robots-Tag', 'noindex');

        Http::assertSent(fn ($request) => $request->url() === 'https://sigma.test/api/system-health' && $request->header('X-Monitor-Key') === ['k-123']);

        $this->post(route('nexora-monitor.logout'));
        $this->get(route('nexora-monitor.index'))->assertSee('Monitor password');
    }

    public function test_not_set_up_is_404_and_the_demo_can_hide_its_health_page(): void
    {
        config(['services.nexora.monitor_password' => '']);
        $this->get(route('nexora-monitor.index'))->assertNotFound();

        config(['services.nexora.health_page' => false]);
        $super = $this->inst['admin'];
        $super->forceFill(['user_type_id' => \DB::table('user_types')->where('code', 'SUPER_ADMIN')->value('id')
            ?? \DB::table('user_types')->insertGetId(['code' => 'SUPER_ADMIN', 'name' => 'SUPER_ADMIN', 'is_active' => 1])])->save();
        $this->actingAs($super->fresh())->get(route('system-health.index'))->assertNotFound();
    }

    public function test_down_back_up_and_problems_are_emailed_once(): void
    {
        Mail::fake();
        $sigmaUp = false;
        Http::fake(function ($request) use (&$sigmaUp) {
            if (str_contains($request->url(), 'sigma.test') && !$sigmaUp) {
                throw new ConnectionException('Connection refused');
            }

            return Http::response($this->health('fail', [
                ['key' => 'backup', 'label' => 'Database backup (Google Drive)', 'status' => 'fail', 'value' => 'Failed (09 Dec, 02:16 AM)', 'detail' => 'Drive upload failed'],
            ]));
        });

        $monitor = app(MonitorSites::class);

        // 1st check: Success backup failed; Sigma down once (not yet reported)
        $lines = $monitor->alert();
        $this->assertCount(1, $lines);
        $this->assertStringContainsString('Success Academy: Database backup', $lines[0]);

        // 2nd: Sigma down twice in a row -> reported; the backup is not repeated
        $lines = $monitor->alert();
        $this->assertSame(['🔴 Sigma is DOWN - Not reachable: Connection refused'], $lines);

        // 3rd: still down: nothing new
        $this->assertSame([], $monitor->alert());

        // Sigma back
        $sigmaUp = true;
        $lines = $monitor->alert();
        $this->assertStringContainsString('Sigma is back up', $lines[0]);

        Mail::assertSent(MonitorSitesMail::class, 3);

        // the daily report: one email with every institute
        $this->artisan('nexora:monitor --email')->assertSuccessful();
        Mail::assertSent(MonitorSitesMail::class, fn ($mail) => $mail->alerts === [] && count($mail->report['sites']) === 2);

        // this site's own nexora:health does not email (the monitor does)
        $this->artisan('nexora:health --email --alert')->assertSuccessful();
        Mail::assertNotSent(SystemHealthMail::class);

        // the email renders
        $html = (new MonitorSitesMail($monitor->check(), ['🔴 Sigma is DOWN']))->render();
        $this->assertStringContainsString('Success Academy', $html);
    }

    public function test_the_sites_list_may_have_quotes(): void
    {
        config(['services.nexora.monitor_sites' => '"Success Academy=https://success.test, Sigma=https://sigma.test/"']);

        $this->assertSame([
            ['name' => 'Success Academy', 'url' => 'https://success.test'],
            ['name' => 'Sigma', 'url' => 'https://sigma.test'],
        ], MonitorSites::sites());
    }

    public function test_a_server_problem_is_shown_once_not_for_every_institute(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response($this->health('warn', [
            ['key' => 'backup', 'label' => 'Database backup (Google Drive)', 'status' => 'ok', 'value' => 'OK', 'detail' => null],
            ['key' => 'load', 'label' => 'Server CPU', 'status' => 'warn', 'value' => '88% busy', 'detail' => null],
        ]))]);

        $monitor = app(MonitorSites::class);
        $report = $monitor->check();

        // each institute is OK; the server is the one to look at
        $this->assertSame(['ok', 'ok'], array_column($report['sites'], 'status'));
        $this->assertSame('warn', $report['status']);
        $this->assertSame([], $report['sites'][0]['problems']);

        $this->assertSame(['⚠️ Server: Server CPU - 88% busy'], $monitor->alert($report));
        $this->assertSame([], $monitor->alert($report));
    }

    public function test_an_old_site_without_the_page_is_a_warning_not_down(): void
    {
        Http::fake(['*' => Http::response('Not Found', 404)]);

        $report = app(MonitorSites::class)->check();
        $this->assertSame(SystemHealthService::WARN, $report['sites'][0]['status']);
        $this->assertStringContainsString('NEXORA_MONITOR_KEY', $report['sites'][0]['detail']);
    }
}
