<?php

namespace App\Services\System;

use App\Models\BackupLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * System Health (Super Admin page, daily email, alert emails).
 *
 * Every check: key, label, status (ok / warn / fail), value, detail.
 * Nothing here changes data: it only reads.
 */
class SystemHealthService
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    /** Set every minute by the scheduler (App\Console\Kernel) */
    public const HEARTBEAT_KEY = 'nexora:scheduler_heartbeat';

    public function snapshot(): array
    {
        $checks = [
            $this->guard('scheduler', 'Scheduler', fn () => $this->scheduler()),
            $this->guard('backup', 'Database backup (Google Drive)', fn () => $this->backup()),
            ...(\App\Services\Backup\FileBackupService::configured()
                ? [$this->guard('files_backup', 'Photos backup (Cloudflare R2)', fn () => $this->filesBackup())]
                : []),
            $this->guard('folders', 'Storage folders writable', fn () => $this->folders()),
            $this->guard('disk', 'Server disk', fn () => $this->disk()),
            $this->guard('memory', 'Server RAM', fn () => $this->memory()),
            $this->guard('load', 'Server CPU', fn () => $this->load()),
            $this->guard('database', 'Database', fn () => $this->database()),
            $this->guard('errors', 'Errors in the log (24 hours)', fn () => $this->logErrors()),
            $this->guard('failed_jobs', 'Failed background jobs (24 hours)', fn () => $this->failedJobs()),
            $this->guard('debug', 'Debug mode', fn () => $this->debugMode()),
        ];

        $statuses = array_column($checks, 'status');

        return [
            'status' => in_array(self::FAIL, $statuses, true) ? self::FAIL : (in_array(self::WARN, $statuses, true) ? self::WARN : self::OK),
            'checked_at' => now()->timezone('Asia/Colombo')->format('d M Y, h:i A'),
            'checks' => $checks,
            'backups' => $this->recentBackups(),
            'today' => $this->guardArray(fn () => $this->activity(now()->toDateString())),
            'yesterday' => $this->guardArray(fn () => $this->activity(now()->subDay()->toDateString())),
            'sizes' => $this->guardArray(fn () => $this->sizes()),
            'app' => [
                'url' => config('app.url'),
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'env' => app()->environment(),
            ],
        ];
    }

    /** The checks that are not OK */
    public function problems(array $snapshot): array
    {
        return array_values(array_filter($snapshot['checks'], fn ($c) => $c['status'] !== self::OK));
    }

    private function guard(string $key, string $label, callable $check): array
    {
        try {
            [$status, $value, $detail] = $check();
        } catch (Throwable $e) {
            [$status, $value, $detail] = [self::WARN, 'Could not check', mb_substr($e->getMessage(), 0, 200)];
        }

        return compact('key', 'label', 'status', 'value', 'detail');
    }

    private function guardArray(callable $fn): array
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            return [];
        }
    }

    private function scheduler(): array
    {
        $last = Cache::get(self::HEARTBEAT_KEY);
        if (!$last) {
            return [self::FAIL, 'Never ran', 'The scheduler is not running: backups, class closing and reminders do not happen. Check the scheduler container (Coolify > app > Logs > scheduler).'];
        }

        $minutes = (int) Carbon::parse($last)->diffInMinutes(now(), true);
        $value = $minutes <= 1 ? 'Ran just now' : "Last ran {$minutes} min ago";

        if ($minutes > 30) {
            return [self::FAIL, $value, 'The scheduler stopped. Check the scheduler container (Coolify > app > Logs > scheduler); without Docker, the schedule:run cron job.'];
        }

        return [$minutes > 5 ? self::WARN : self::OK, $value, null];
    }

    private function backup(): array
    {
        $last = BackupLog::query()->where('action', 'automatic')->latest('id')->first();
        if (!$last) {
            return [self::WARN, 'No backup yet', 'The daily backup runs at 2:15 AM.'];
        }

        $at = Carbon::parse($last->completed_at ?? $last->started_at ?? $last->created_at);
        $when = $at->timezone('Asia/Colombo')->format('d M, h:i A');

        if ($last->status === 'failed') {
            return [self::FAIL, "Failed ({$when})", mb_substr((string) $last->message, 0, 300)];
        }

        if ($last->status !== 'success') {
            return [$at->lt(now()->subHours(2)) ? self::FAIL : self::WARN, "Did not finish ({$when})", 'Started but not finished.'];
        }

        if ($at->lt(now()->subHours(26))) {
            return [self::FAIL, "Last OK {$when}", 'No backup in the last 26 hours.'];
        }

        return [self::OK, "OK ({$when})", $last->file_name];
    }

    /** backup:files (photos to R2): last run, like the database backup */
    private function filesBackup(): array
    {
        $last = BackupLog::query()->where('action', 'files')->latest('id')->first();
        if (!$last) {
            return [self::WARN, 'No backup yet', 'The photo backup runs at 2:45 AM. Run: php artisan backup:files'];
        }

        $at = Carbon::parse($last->completed_at ?? $last->started_at ?? $last->created_at);
        $when = $at->timezone('Asia/Colombo')->format('d M, h:i A');

        if ($last->status === 'failed') {
            return [self::FAIL, "Failed ({$when})", mb_substr((string) $last->message, 0, 300)];
        }

        if ($last->status !== 'success') {
            return [$at->lt(now()->subHours(3)) ? self::FAIL : self::WARN, "Did not finish ({$when})", 'Started but not finished.'];
        }

        if ($at->lt(now()->subHours(26))) {
            return [self::FAIL, "Last OK {$when}", 'No photo backup in the last 26 hours.'];
        }

        if (str_contains((string) $last->message, 'Warning:')) {
            return [self::WARN, "OK with a warning ({$when})", mb_substr((string) $last->message, 0, 300)];
        }

        return [self::OK, "OK ({$when})", null];
    }

    /** Root-owned cache files stop the site (500); see storage / bootstrap/cache */
    private function folders(): array
    {
        $bad = [];
        foreach ([storage_path('framework/cache'), storage_path('framework/views'), storage_path('framework/sessions'), storage_path('logs'), base_path('bootstrap/cache'), storage_path('app/public')] as $dir) {
            if (is_dir($dir) && !is_writable($dir)) {
                $bad[] = str_replace(base_path() . '/', '', $dir);
            }
        }

        // cache folders (data/ab and data/ab/cd): the site writes new cache
        // files in them; a root-owned one (made by the scheduler or the
        // terminal) gives a 500. bootstrap/cache/*.php made by root are fine:
        // the site only reads them.
        $checked = 0;
        foreach (glob(storage_path('framework/cache/data/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            foreach (array_merge([$dir], glob($dir . '/*', GLOB_ONLYDIR) ?: []) as $sub) {
                if (++$checked > 20000) {
                    break 2;
                }
                if (!is_writable($sub)) {
                    $bad[] = str_replace(base_path() . '/', '', $sub);
                }
            }
        }

        if ($bad) {
            return [self::FAIL, count($bad) . ' not writable', 'Run: chown -R www-data:www-data storage bootstrap/cache  (' . implode(', ', array_slice($bad, 0, 5)) . ')'];
        }

        return [self::OK, 'OK', null];
    }

    private function disk(): array
    {
        $total = @disk_total_space(storage_path());
        $free = @disk_free_space(storage_path());
        if (!$total) {
            return [self::WARN, 'Unknown', null];
        }

        $used = round(100 - ($free / $total * 100));
        $value = "{$used}% used (" . $this->bytes($free) . ' free of ' . $this->bytes($total) . ')';

        return [$used >= 90 ? self::FAIL : ($used >= 80 ? self::WARN : self::OK), $value, $used >= 80 ? 'Free space on the VPS (old Docker images / logs / backups).' : null];
    }

    private function memory(): array
    {
        $info = @file_get_contents('/proc/meminfo');
        if (!$info || !preg_match('/MemTotal:\s+(\d+)/', $info, $t) || !preg_match('/MemAvailable:\s+(\d+)/', $info, $a)) {
            return [self::OK, 'Unknown', null];
        }

        $total = (int) $t[1] * 1024;
        $available = (int) $a[1] * 1024;
        $used = round(100 - ($available / $total * 100));

        return [$used >= 95 ? self::FAIL : ($used >= 90 ? self::WARN : self::OK), "{$used}% used (" . $this->bytes($available) . ' free of ' . $this->bytes($total) . ')', null];
    }

    /**
     * How busy the CPU really is (measured for half a second). The load
     * average alone is not used: with many containers (Docker health checks
     * start short processes all the time) it is high while the CPU is idle.
     */
    private function load(): array
    {
        $cores = max(1, (int) preg_match_all('/^processor/m', (string) @file_get_contents('/proc/cpuinfo')));
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
        $loadText = $load ? ' · load ' . round($load[1], 2) . " on {$cores} cores" : '';

        $first = $this->cpuTimes();
        usleep(500000);
        $second = $this->cpuTimes();

        if (!$first || !$second || $second['total'] <= $first['total']) {
            return [self::OK, 'Unknown' . $loadText, null];
        }

        $busy = (int) round(100 * (1 - ($second['idle'] - $first['idle']) / ($second['total'] - $first['total'])));
        $busy = max(0, min(100, $busy));

        return [$busy >= 95 ? self::FAIL : ($busy >= 85 ? self::WARN : self::OK), "{$busy}% busy" . $loadText, null];
    }

    /** @return array{idle:int, total:int}|null  from the first line of /proc/stat */
    private function cpuTimes(): ?array
    {
        $line = strtok((string) @file_get_contents('/proc/stat'), "\n");
        if (!$line || !str_starts_with($line, 'cpu ')) {
            return null;
        }

        $v = array_map('intval', array_slice(preg_split('/\s+/', trim($line)), 1, 8));
        if (count($v) < 5) {
            return null;
        }

        // user nice system idle iowait irq softirq steal
        return ['idle' => $v[3] + $v[4], 'total' => array_sum($v)];
    }

    private function database(): array
    {
        $start = microtime(true);
        DB::select('select 1');
        $ms = (int) round((microtime(true) - $start) * 1000);

        return [$ms > 500 ? self::WARN : self::OK, "Connected ({$ms} ms)", null];
    }

    private function logErrors(): array
    {
        $since = now()->subDay();
        $count = 0;
        $lastMessage = null;

        foreach ([now(), now()->subDay()] as $day) {
            $file = storage_path('logs/laravel-' . $day->format('Y-m-d') . '.log');
            if (!is_file($file)) {
                $file = storage_path('logs/laravel.log');
            }
            foreach ($this->tailLines($file, 4 * 1024 * 1024) as $line) {
                if (preg_match('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\]\s+\w+\.(ERROR|CRITICAL|ALERT|EMERGENCY):\s*(.*)$/', $line, $m)
                    && Carbon::parse($m[1])->gte($since)) {
                    $count++;
                    $lastMessage = mb_substr($m[3], 0, 200);
                }
            }
            if ($file === storage_path('logs/laravel.log')) {
                break;
            }
        }

        if ($count === 0) {
            return [self::OK, 'None', null];
        }

        return [$count >= 50 ? self::FAIL : self::WARN, $count . ' error' . ($count === 1 ? '' : 's'), 'Last: ' . $lastMessage . ' (Super Admin > Laravel Logs)'];
    }

    private function failedJobs(): array
    {
        if (!Schema::hasTable('failed_jobs')) {
            return [self::OK, 'None', null];
        }

        $count = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        return [$count ? self::WARN : self::OK, $count ? "{$count} failed" : 'None', null];
    }

    private function debugMode(): array
    {
        if (config('app.debug') && app()->environment('production')) {
            return [self::WARN, 'ON', 'APP_DEBUG=true shows code details to users when something goes wrong. Set APP_DEBUG=false.'];
        }

        return [self::OK, config('app.debug') ? 'ON (not production)' : 'OFF', null];
    }

    private function recentBackups(): array
    {
        try {
            return BackupLog::query()->latest('id')->limit(10)->get()->map(fn (BackupLog $b) => [
                'action' => $b->action,
                'status' => $b->status,
                'file' => $b->file_name,
                'at' => Carbon::parse($b->completed_at ?? $b->started_at ?? $b->created_at)->timezone('Asia/Colombo')->format('d M Y, h:i A'),
                'message' => $b->status === 'failed' ? mb_substr((string) $b->message, 0, 200) : null,
            ])->all();
        } catch (Throwable $e) {
            return [];
        }
    }

    private function activity(string $date): array
    {
        $payments = DB::table('payments')->where('status', 'completed')->whereDate('paid_at', $date)
            ->when(Schema::hasColumn('payments', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'));

        return [
            'date' => Carbon::parse($date)->format('d M Y'),
            'payments' => (clone $payments)->count(),
            'collected' => (float) (clone $payments)->sum('amount'),
            'attendance' => DB::table('student_attendances')->whereDate('attended_at', $date)->count(),
            'new_students' => DB::table('students')->whereDate('created_at', $date)->count(),
        ];
    }

    /** Database and uploaded files size (counted once an hour) */
    private function sizes(): array
    {
        return Cache::remember('nexora:health_sizes', 3600, function () {
            $db = null;
            if (DB::getDriverName() === 'mysql') {
                $db = (int) DB::table('information_schema.tables')
                    ->where('table_schema', DB::getDatabaseName())
                    ->sum(DB::raw('data_length + index_length'));
            }

            $files = 0;
            $dir = storage_path('app/public');
            if (is_dir($dir)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $file) {
                    $files += $file->getSize();
                }
            }

            return [
                'database' => $db !== null ? $this->bytes($db) : null,
                'files' => $this->bytes($files),
                'students' => DB::table('students')->count(),
            ];
        });
    }

    /** The last lines of a file (at most $bytes from the end) */
    private function tailLines(string $file, int $bytes): array
    {
        if (!is_file($file) || !is_readable($file)) {
            return [];
        }

        $size = filesize($file);
        $handle = fopen($file, 'rb');
        if ($size > $bytes) {
            fseek($handle, $size - $bytes);
            fgets($handle); // half line
        }
        $text = stream_get_contents($handle);
        fclose($handle);

        return preg_split('/\R/', (string) $text) ?: [];
    }

    private function bytes(float|int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, $i >= 3 ? 1 : 0) . ' ' . $units[$i];
    }
}
