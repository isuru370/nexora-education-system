<?php

namespace App\Support;

use App\Models\DashboardBanner;
use App\Models\User;
use App\Services\System\MonitorSites;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Dashboard banners: festivals (New Year, Avurudu, Vesak...) and new
 * features, on the admin / cashier / teacher dashboards.
 *
 * Only Nexora makes and turns them off, on the monitor site
 * (edu.nexorait.lk/nexora-monitor/banners). Institutes have no setting:
 * every 10 minutes they ask the monitor site (banners:sync, header
 * X-Monitor-Key) and keep the list in the cache. The dashboard only reads
 * the cache, so a slow or down monitor site never slows a dashboard.
 * Users cannot close a banner; it shows until its last day or until Nexora
 * turns it off.
 */
class DashboardBanners
{
    public const CACHE_KEY = 'nexora.dashboard_banners';

    public const THEMES = [
        'plain' => 'Plain (news / new feature)',
        'new_year' => 'New Year (fireworks)',
        'avurudu' => 'Sinhala & Tamil New Year',
        'vesak' => 'Vesak / Poson (lanterns)',
        'christmas' => 'Christmas (snow)',
        'deepavali' => 'Deepavali / Thai Pongal (lamps)',
    ];

    public const ROLES = [
        'ADMIN' => 'Admin',
        'BRANCH_ADMIN' => 'Branch admin',
        'USER' => 'Cashier',
        'TEACHER' => 'Teacher',
    ];

    /** Ready texts for the "Add" form (dates for the year being made) */
    public static function templates(int $year): array
    {
        return [
            'new_year' => [
                'title' => 'Happy New Year ' . $year . '!', 'language' => 'en', 'theme' => 'new_year',
                'message' => 'Wishing all our students, teachers and staff a happy and successful year.',
                'starts_on' => "$year-01-01", 'ends_on' => "$year-01-03",
            ],
            'new_year_si' => [
                'title' => 'සුභ නව වසරක් වේවා! ' . $year, 'language' => 'si', 'theme' => 'new_year',
                'message' => 'අපගේ සියලු සිසුන්ට, ගුරුවරුන්ට සහ කාර්ය මණ්ඩලයට සතුටින් හා සාර්ථකත්වයෙන් පිරි වසරක් වේවා!',
                'starts_on' => "$year-01-01", 'ends_on' => "$year-01-03",
            ],
            'avurudu' => [
                'title' => 'සුභ අලුත් අවුරුද්දක් වේවා!', 'language' => 'si', 'theme' => 'avurudu',
                'message' => 'සියලු දෙනාටම සාමය, සතුට හා සෞභාග්‍යය පිරි සිංහල හා දෙමළ අලුත් අවුරුද්දක් වේවා!',
                'starts_on' => "$year-04-12", 'ends_on' => "$year-04-15",
            ],
            'vesak' => [
                'title' => 'සුභ වෙසක් මංගල්‍යයක් වේවා!', 'language' => 'si', 'theme' => 'vesak',
                'message' => 'මෛත්‍රියෙන් හා කරුණාවෙන් පිරි වෙසක් මංගල්‍යයක් වේවා!',
                'starts_on' => '', 'ends_on' => '',
            ],
            'christmas' => [
                'title' => 'Merry Christmas!', 'language' => 'en', 'theme' => 'christmas',
                'message' => 'Wishing you peace, joy and a wonderful Christmas.',
                'starts_on' => "$year-12-24", 'ends_on' => "$year-12-26",
            ],
            'deepavali' => [
                'title' => 'Happy Deepavali!', 'language' => 'en', 'theme' => 'deepavali',
                'message' => 'May the festival of lights bring joy to you and your family.',
                'starts_on' => '', 'ends_on' => '',
            ],
            'feature' => [
                'title' => 'New: ', 'language' => 'en', 'theme' => 'plain',
                'message' => '', 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(6)->toDateString(),
            ],
        ];
    }

    /** Monitor site: banners for one institute host (today and later) */
    public static function feedFor(?string $host): array
    {
        $host = strtolower(trim((string) $host));

        return DashboardBanner::query()
            ->where('is_active', true)
            ->whereDate('ends_on', '>=', now()->toDateString())
            ->orderBy('starts_on')
            ->get()
            ->filter(fn (DashboardBanner $banner) => empty($banner->sites)
                || in_array($host, array_map('strtolower', $banner->sites), true))
            ->map->toFeed()
            ->values()
            ->all();
    }

    /** Institute hosts of the monitor sites, for the "which institutes" ticks */
    public static function siteOptions(): array
    {
        return collect(MonitorSites::sites())
            ->mapWithKeys(fn (array $site) => [strtolower((string) parse_url($site['url'], PHP_URL_HOST)) => $site['name']])
            ->all();
    }

    public static function thisHost(): string
    {
        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    /**
     * Institute: ask the monitor site and keep the list. On the monitor
     * site itself, read its own table. Returns false when it could not ask.
     */
    public static function sync(): bool
    {
        if (MonitorSites::enabled()) {
            Cache::forever(self::CACHE_KEY, self::feedFor(self::thisHost()));

            return true;
        }

        $key = (string) config('services.nexora.monitor_key');
        $url = rtrim((string) config('services.nexora.banners_url'), '/');

        if ($key === '' || $url === '') {
            return false;
        }

        try {
            $response = Http::timeout(8)
                ->withHeaders(['X-Monitor-Key' => $key, 'Accept' => 'application/json'])
                ->get($url . '/api/dashboard-banners', ['site' => self::thisHost()]);
        } catch (Throwable $e) {
            return false;
        }

        if (!$response->ok() || !is_array($response->json('banners'))) {
            // a wrong answer keeps the last good list (its dates still end it)
            return false;
        }

        Cache::forever(self::CACHE_KEY, $response->json('banners'));

        return true;
    }

    /** Banners to show this user now (from the cache only) */
    public static function forUser(?User $user): array
    {
        if (!$user) {
            return [];
        }

        $role = strtoupper((string) optional($user->userType)->code);
        $today = now()->toDateString();

        return collect(Cache::get(self::CACHE_KEY, []))
            ->filter(fn ($banner) => is_array($banner)
                && ($banner['starts_on'] ?? '9999') <= $today
                && ($banner['ends_on'] ?? '0000') >= $today
                && ($role === 'SUPER_ADMIN' || in_array($role, (array) ($banner['roles'] ?? []), true)))
            ->map(fn (array $banner) => $banner + [
                'theme' => 'plain',
                'safe_link' => self::safeLink($banner['link_url'] ?? null),
            ])
            ->values()
            ->take(3)
            ->all();
    }

    /** Only http(s) links or a path on this site */
    protected static function safeLink(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return url($url);
        }

        return preg_match('#^https://#i', $url) ? $url : null;
    }

    public static function dateLabel(string $date): string
    {
        return Carbon::parse($date)->format('d M Y');
    }
}
