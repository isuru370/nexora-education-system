<?php

namespace App\Services\System;

use App\Mail\MonitorSitesMail;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * The Nexora monitor site (edu.nexorait.lk/nexora-monitor): asks every
 * institute's /api/system-health and puts them on one page / one email.
 *
 * Site status: ok / warn / fail (from its checks), or down (no answer).
 */
class MonitorSites
{
    public const DOWN = 'down';

    /** A site is reported down after this many failed checks in a row (5 min apart) */
    public const DOWN_AFTER = 2;

    /** Checks of the server itself: every institute on the VPS shows the same, so they are shown once */
    public const SERVER_CHECKS = ['disk', 'memory', 'load'];

    /** @return array<int, array{name:string, url:string}> */
    public static function sites(): array
    {
        $sites = [];
        foreach (preg_split('/[,\n;]+/', (string) config('services.nexora.monitor_sites')) as $item) {
            $item = trim($item, " \t\r\"'");
            if ($item === '') {
                continue;
            }
            [$name, $url] = str_contains($item, '=') ? array_map('trim', explode('=', $item, 2)) : [null, $item];
            $url = rtrim($url, '/');
            if (!preg_match('#^https?://#i', $url)) {
                continue;
            }
            $sites[] = ['name' => $name ?: parse_url($url, PHP_URL_HOST), 'url' => $url];
        }

        return $sites;
    }

    public static function enabled(): bool
    {
        return self::sites() !== [];
    }

    /** Every site, asked at the same time */
    public function check(): array
    {
        $sites = self::sites();
        $key = (string) config('services.nexora.monitor_key');

        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn ($i) => $pool->as((string) $i)
                ->timeout(20)
                ->connectTimeout(8)
                ->withHeaders(['X-Monitor-Key' => $key, 'Accept' => 'application/json'])
                ->get($sites[$i]['url'] . '/api/system-health'),
            array_keys($sites)
        ));

        $results = [];
        foreach ($sites as $i => $site) {
            $results[] = $this->result($site, $responses[(string) $i] ?? null);
        }

        // the server's checks, once (from the first institute that answered)
        $server = collect($results)->first(fn ($s) => $s['health']);
        $serverChecks = array_values(array_filter($server['health']['checks'] ?? [], fn ($c) => in_array($c['key'] ?? '', self::SERVER_CHECKS, true)));
        $serverProblems = array_values(array_filter($serverChecks, fn ($c) => ($c['status'] ?? 'ok') !== 'ok'));

        // an institute's status without the server's checks
        foreach ($results as &$result) {
            if ($result['health'] && !in_array($result['status'], [self::DOWN], true)) {
                $own = array_column($result['problems'], 'status');
                $result['status'] = $result['detail'] ? SystemHealthService::WARN : $this->worst($own ?: [SystemHealthService::OK]);
            }
        }
        unset($result);

        $statuses = array_merge(array_column($results, 'status'), array_column($serverProblems, 'status'));

        return [
            'status' => $this->worst($statuses),
            'checked_at' => now()->timezone('Asia/Colombo')->format('d M Y, h:i A'),
            'sites' => $results,
            'server' => $serverChecks,
            'server_problems' => $serverProblems,
        ];
    }

    private function result(array $site, mixed $response): array
    {
        $base = $site + ['slug' => Str::slug($site['name']), 'ms' => null, 'health' => null, 'problems' => []];

        if (!$response instanceof Response) {
            $error = $response instanceof Throwable ? $response->getMessage() : 'No answer';

            return $base + ['status' => self::DOWN, 'detail' => 'Not reachable: ' . mb_substr($error, 0, 160)];
        }

        $base['ms'] = (int) round(($response->handlerStats()['total_time'] ?? 0) * 1000) ?: null;

        if ($response->status() === 404) {
            // the site answers, but not this page: old version or no / wrong key
            return $base + ['status' => SystemHealthService::WARN, 'detail' => 'Site is up, but System Health is not on it yet (deploy the latest main, set the same NEXORA_MONITOR_KEY).'];
        }

        if ($response->serverError() || !is_array($response->json('checks'))) {
            return $base + ['status' => self::DOWN, 'detail' => 'Error ' . $response->status()];
        }

        $health = $response->json();
        $base['health'] = $health;
        // the institute's own problems; the server's are shown once (serverProblems)
        $base['problems'] = array_values(array_filter($health['checks'], fn ($c) => ($c['status'] ?? 'ok') !== 'ok'
            && !in_array($c['key'] ?? '', self::SERVER_CHECKS, true)));

        return $base + ['status' => in_array($health['status'] ?? null, ['ok', 'warn', 'fail'], true) ? $health['status'] : 'warn', 'detail' => null];
    }

    private function worst(array $statuses): string
    {
        foreach ([self::DOWN, SystemHealthService::FAIL, SystemHealthService::WARN] as $status) {
            if (in_array($status, $statuses, true)) {
                return $status;
            }
        }

        return SystemHealthService::OK;
    }

    public function sendReport(?array $report = null): bool
    {
        return $this->send(new MonitorSitesMail($report ?? $this->check()));
    }

    /**
     * New problems only: a site down (after DOWN_AFTER checks in a row),
     * a site back up, and each other problem once a day.
     *
     * @return array<int, string> the lines emailed
     */
    public function alert(?array $report = null): array
    {
        $report ??= $this->check();
        $lines = [];
        $today = now()->toDateString();

        foreach ($report['sites'] as $site) {
            $fails = 'monitor:fails:' . $site['slug'];
            $downKey = 'monitor:down:' . $site['slug'];

            if ($site['status'] === self::DOWN) {
                $count = (int) Cache::get($fails, 0) + 1;
                Cache::put($fails, $count, now()->addDay());
                if ($count >= self::DOWN_AFTER && Cache::add($downKey, now()->toIso8601String(), now()->addDays(7))) {
                    $lines[] = "🔴 {$site['name']} is DOWN - {$site['detail']}";
                }

                continue;
            }

            Cache::forget($fails);
            if ($since = Cache::pull($downKey)) {
                $minutes = (int) \Illuminate\Support\Carbon::parse($since)->diffInMinutes(now(), true);
                $lines[] = "🟢 {$site['name']} is back up (down about " . ($minutes + 5 * (self::DOWN_AFTER - 1)) . ' min)';
            }

            if ($site['detail'] && Cache::add("monitor:note:{$today}:{$site['slug']}", true, now()->addDay())) {
                $lines[] = "⚠️ {$site['name']}: {$site['detail']}";
            }

            foreach ($site['problems'] as $check) {
                if (Cache::add("monitor:problem:{$today}:{$site['slug']}:{$check['key']}:{$check['status']}", true, now()->addDay())) {
                    $icon = $check['status'] === 'fail' ? '🔴' : '⚠️';
                    $lines[] = "{$icon} {$site['name']}: {$check['label']} - {$check['value']}" . (!empty($check['detail']) ? " ({$check['detail']})" : '');
                }
            }
        }

        foreach ($report['server_problems'] ?? [] as $check) {
            if (Cache::add("monitor:problem:{$today}:server:{$check['key']}:{$check['status']}", true, now()->addDay())) {
                $icon = $check['status'] === 'fail' ? '🔴' : '⚠️';
                $lines[] = "{$icon} Server: {$check['label']} - {$check['value']}";
            }
        }

        if ($lines && !$this->send(new MonitorSitesMail($report, $lines))) {
            return [];
        }

        return $lines;
    }

    private function send(MonitorSitesMail $mail): bool
    {
        $to = SystemHealthMailer::to();
        if (!$to) {
            return false;
        }

        try {
            Mail::to($to)->send($mail);

            return true;
        } catch (Throwable $e) {
            Log::error('Monitor email failed', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
