<?php

namespace Tests\Feature\System;

use App\Http\Controllers\Web\System\NexoraMonitorController;
use App\Models\DashboardBanner;
use App\Support\DashboardBanners;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsInstitute;
use Tests\TestCase;

/**
 * Dashboard banners: made by Nexora on the monitor site, read by every
 * institute, shown on the dashboards on their dates.
 */
class DashboardBannersTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInstitute;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-01 10:00:00');
        Cache::forget(DashboardBanners::CACHE_KEY);
        config(['services.nexora.monitor_key' => 'secret-key', 'app.url' => 'https://successedu.nexorait.lk']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function monitorSite(): void
    {
        config([
            'services.nexora.monitor_password' => 'pw',
            'services.nexora.monitor_sites' => 'Success Academy=https://successedu.nexorait.lk, Sigma=https://sigmaedu.nexorait.lk',
        ]);
    }

    private function banner(array $extra = []): DashboardBanner
    {
        return DashboardBanner::create($extra + [
            'title' => 'Happy New Year 2027!', 'message' => 'Best wishes', 'language' => 'en', 'theme' => 'new_year',
            'starts_on' => '2027-01-01', 'ends_on' => '2027-01-03', 'roles' => ['ADMIN', 'USER'], 'sites' => null, 'is_active' => true,
        ]);
    }

    public function test_only_nexora_with_the_monitor_password_can_make_banners(): void
    {
        $this->monitorSite();

        $this->post(route('nexora-monitor.banners.store'), ['title' => 'X'])->assertForbidden();
        $this->get(route('nexora-monitor.banners.index'))->assertRedirect(route('nexora-monitor.index'));

        $this->withSession([NexoraMonitorController::SESSION_KEY => now()->addHour()->timestamp])
            ->post(route('nexora-monitor.banners.store'), [
                'title' => 'සුභ නව වසරක් වේවා!', 'language' => 'si', 'theme' => 'new_year',
                'starts_on' => '2027-01-01', 'ends_on' => '2027-01-03', 'roles' => ['ADMIN', 'TEACHER'], 'all_sites' => 1,
            ])->assertSessionHasNoErrors()->assertRedirect(route('nexora-monitor.banners.index'));

        $this->assertSame(1, DashboardBanner::count());
        $this->assertNull(DashboardBanner::first()->sites);

        $this->withSession([NexoraMonitorController::SESSION_KEY => now()->addHour()->timestamp])
            ->get(route('nexora-monitor.banners.index'))->assertOk()->assertSee('Showing now');
    }

    public function test_banners_page_is_404_on_an_institute(): void
    {
        $this->get(route('nexora-monitor.banners.index'))->assertNotFound();
        $this->getJson('/api/dashboard-banners?site=x', ['X-Monitor-Key' => 'secret-key'])->assertNotFound();
    }

    public function test_api_needs_the_key_and_gives_only_that_institutes_banners(): void
    {
        $this->monitorSite();
        $this->banner();
        $this->banner(['title' => 'Only Sigma', 'sites' => ['sigmaedu.nexorait.lk']]);
        $this->banner(['title' => 'Old', 'starts_on' => '2026-12-24', 'ends_on' => '2026-12-26']);
        $this->banner(['title' => 'Turned off', 'is_active' => false]);

        $this->getJson('/api/dashboard-banners?site=successedu.nexorait.lk')->assertNotFound();

        $titles = collect($this->getJson('/api/dashboard-banners?site=successedu.nexorait.lk', ['X-Monitor-Key' => 'secret-key'])
            ->assertOk()->json('banners'))->pluck('title')->all();

        $this->assertSame(['Happy New Year 2027!'], $titles);
    }

    public function test_institute_syncs_and_shows_on_the_dashboard_by_role_and_date(): void
    {
        $this->buildInstitute();
        $feed = $this->banner()->toFeed();
        DashboardBanner::query()->delete();   // an institute has none of its own
        Http::swap(new \Illuminate\Http\Client\Factory());   // TestCase fakes every request
        Http::fake(['edu.nexorait.lk/api/dashboard-banners*' => Http::response(['banners' => [$feed]])]);

        $this->artisan('banners:sync')->assertSuccessful();
        Http::assertSent(fn ($request) => $request->hasHeader('X-Monitor-Key', 'secret-key')
            && str_contains($request->url(), 'site=successedu.nexorait.lk'));

        $this->actingAs($this->inst['admin'])->get('/dashboard')->assertOk()->assertSee('Happy New Year 2027!');

        // not for teachers (roles), and gone after the last day
        $this->assertSame([], DashboardBanners::forUser($this->makeRoleUser('TEACHER', $this->inst['b1'])));
        Carbon::setTestNow('2027-01-04 08:00:00');
        $this->assertSame([], DashboardBanners::forUser($this->inst['admin']));
    }

    public function test_a_down_monitor_site_keeps_the_last_list(): void
    {
        Cache::forever(DashboardBanners::CACHE_KEY, [$this->banner()->toFeed()]);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response('down', 500)]);

        $this->artisan('banners:sync')->assertSuccessful();

        $this->assertCount(1, Cache::get(DashboardBanners::CACHE_KEY));
    }

    public function test_a_bad_link_is_not_shown(): void
    {
        $this->buildInstitute();
        Cache::forever(DashboardBanners::CACHE_KEY, [$this->banner(['link_url' => 'javascript:alert(1)'])->toFeed()]);

        $banner = DashboardBanners::forUser($this->inst['admin'])[0];
        $this->assertNull($banner['safe_link']);
    }
}
