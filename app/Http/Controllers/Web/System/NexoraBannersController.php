<?php

namespace App\Http\Controllers\Web\System;

use App\Http\Controllers\Controller;
use App\Models\DashboardBanner;
use App\Services\System\MonitorSites;
use App\Support\DashboardBanners;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Nexora Monitor > Banners (monitor site only, monitor password): Nexora
 * makes, edits and turns off the dashboard banners of every institute.
 */
class NexoraBannersController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless((string) config('services.nexora.monitor_password') !== '' && MonitorSites::enabled(), 404);
        abort_unless((int) $request->session()->get(NexoraMonitorController::SESSION_KEY, 0) > now()->timestamp, 403);
    }

    public function index(Request $request)
    {
        abort_unless((string) config('services.nexora.monitor_password') !== '' && MonitorSites::enabled(), 404);

        if ((int) $request->session()->get(NexoraMonitorController::SESSION_KEY, 0) <= now()->timestamp) {
            return redirect()->route('nexora-monitor.index');
        }

        $year = now()->month === 12 ? now()->year + 1 : now()->year;

        return response()->view('nexora-monitor.banners', [
            'banners' => DashboardBanner::query()->orderByDesc('ends_on')->orderByDesc('id')->get(),
            'themes' => DashboardBanners::THEMES,
            'roles' => DashboardBanners::ROLES,
            'sites' => DashboardBanners::siteOptions(),
            'templates' => DashboardBanners::templates(now()->year) + ['next_new_year' => DashboardBanners::templates($year)['new_year']],
            'edit' => $request->filled('edit') ? DashboardBanner::find((int) $request->query('edit')) : null,
        ])->header('X-Robots-Tag', 'noindex');
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:500'],
            'language' => ['required', Rule::in(['si', 'en'])],
            'theme' => ['required', Rule::in(array_keys(DashboardBanners::THEMES))],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'before_or_equal:' . now()->addYear()->toDateString()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => [Rule::in(array_keys(DashboardBanners::ROLES))],
            'all_sites' => ['nullable', 'boolean'],
            'sites' => ['nullable', 'array'],
            'sites.*' => ['string', 'max:255'],
            'link_url' => ['nullable', 'string', 'max:255', 'regex:#^(https://|/(?!/))#i'],
            'link_text' => ['nullable', 'string', 'max:60'],
        ], [
            'roles.required' => 'Tick who sees it.',
            'link_url.regex' => 'The link must start with https:// or /.',
        ]);

        $sites = $request->boolean('all_sites') ? null : array_values(array_intersect(
            array_map('strtolower', $data['sites'] ?? []),
            array_keys(DashboardBanners::siteOptions())
        ));

        if ($sites === []) {
            abort(back()->withInput()->withErrors(['sites' => 'Tick "Every institute" or at least one institute.']));
        }

        return [
            'title' => $data['title'],
            'message' => $data['message'] ?? null,
            'language' => $data['language'],
            'theme' => $data['theme'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'roles' => array_values($data['roles']),
            'sites' => $sites,
            'link_url' => $data['link_url'] ?? null,
            'link_text' => $data['link_text'] ?? null,
        ];
    }

    public function store(Request $request)
    {
        $this->guard($request);
        DashboardBanner::create($this->validated($request) + ['is_active' => true]);
        DashboardBanners::sync();

        return redirect()->route('nexora-monitor.banners.index')
            ->with('success', 'Banner saved. Institutes show it within 10 minutes (on its dates).');
    }

    public function update(Request $request, DashboardBanner $banner)
    {
        $this->guard($request);
        $banner->update($this->validated($request));
        DashboardBanners::sync();

        return redirect()->route('nexora-monitor.banners.index')->with('success', 'Banner updated. Institutes change within 10 minutes.');
    }

    public function toggle(Request $request, DashboardBanner $banner)
    {
        $this->guard($request);
        $banner->update(['is_active' => !$banner->is_active]);
        DashboardBanners::sync();

        return back()->with('success', $banner->is_active
            ? 'Banner is on again.'
            : 'Banner is off. It goes from every institute within 10 minutes.');
    }

    public function destroy(Request $request, DashboardBanner $banner)
    {
        $this->guard($request);
        $banner->delete();
        DashboardBanners::sync();

        return back()->with('success', 'Banner deleted. It goes from every institute within 10 minutes.');
    }
}
