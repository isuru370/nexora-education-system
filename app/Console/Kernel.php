<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        \App\Console\Commands\SendPortalCredentials::class,
    ];

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('disable:expired-students')->dailyAt('00:00');

        // System Health: "the scheduler is running" + daily report + alerts
        $schedule->call(fn () => \Illuminate\Support\Facades\Cache::put(
            \App\Services\System\SystemHealthService::HEARTBEAT_KEY,
            now()->toIso8601String(),
            now()->addDays(2)
        ))->everyMinute()->name('nexora:scheduler-heartbeat');

        $schedule->command('nexora:health --email')
            ->dailyAt('08:00')
            ->timezone('Asia/Colombo');

        $schedule->command('nexora:health --alert')
            ->everyFifteenMinutes()
            ->withoutOverlapping();

        // Monitor site only (NEXORA_MONITOR_SITES, edu.nexorait.lk): every
        // institute in one email + down / problem alerts
        $schedule->command('nexora:monitor --email')
            ->dailyAt('08:00')
            ->timezone('Asia/Colombo')
            ->when(fn () => \App\Services\System\MonitorSites::enabled());

        $schedule->command('nexora:monitor --alert')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->when(fn () => \App\Services\System\MonitorSites::enabled());

        // Dashboard banners made by Nexora on the monitor site (cache only;
        // a down monitor site keeps the last list)
        $schedule->command('banners:sync')
            ->everyTenMinutes()
            ->withoutOverlapping(5)
            ->runInBackground()
            ->when(fn () => \App\Services\System\MonitorSites::enabled() || (string) config('services.nexora.monitor_key') !== '');

        $schedule->command('backup:database')
            ->dailyAt('02:15')
            ->timezone('Asia/Colombo');

        // Student photos / uploads -> Cloudflare R2 (only new and changed
        // files). Does nothing until BACKUP_R2_* is set.
        $schedule->command('backup:files')
            ->dailyAt('02:45')
            ->timezone('Asia/Colombo')
            ->withoutOverlapping(120)
            ->when(fn () => \App\Services\Backup\FileBackupService::configured());

        // "Promote Class": close the old class on the new class's start date
        $schedule->command('nexora:apply-class-promotions')->hourly();

        // Every 15 minutes: a class is closed 3 hours after its own end time
        // (attended -> completed, nobody attended -> cancelled), so late
        // students can still be marked and evening classes are not closed early.
        $schedule->command('class-schedules:complete-finished')
            ->everyFifteenMinutes()
            ->withoutOverlapping();

        // A class whose last 8 class days in a row were cancelled is stopped
        // (Academic > Stopped Classes, where it can be made active again)
        $schedule->command('classes:stop-cancelled')
            ->dailyAt('01:10')
            ->timezone('Asia/Colombo')
            ->withoutOverlapping();

        // Courses (does nothing when the "courses" feature is off)
        $schedule->command('course-sessions:complete-finished')
            ->dailyAt('20:45')
            ->timezone('Asia/Colombo');

        // Parents: unpaid course installment due in 3 days / today
        $schedule->command('course-installments:remind')
            ->dailyAt('09:00')
            ->timezone('Asia/Colombo');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
