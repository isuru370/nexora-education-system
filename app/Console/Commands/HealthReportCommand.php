<?php

namespace App\Console\Commands;

use App\Services\System\SystemHealthMailer;
use App\Services\System\SystemHealthService;
use Illuminate\Console\Command;

/**
 * System Health (Super Admin > System Health):
 *   nexora:health          print the checks
 *   nexora:health --email  email the full report (every morning 8:00)
 *   nexora:health --alert  email new problems only (every 15 minutes)
 */
class HealthReportCommand extends Command
{
    protected $signature = 'nexora:health {--email : Email the full report} {--alert : Email new problems only}';

    protected $description = 'System health: scheduler, backup, disk, RAM, errors (and email it to NEXORA_MONITOR_EMAIL)';

    public function handle(SystemHealthService $health, SystemHealthMailer $mailer): int
    {
        $snapshot = $health->snapshot();

        $this->table(['Check', 'Status', 'Value'], array_map(
            fn ($c) => [$c['label'], strtoupper($c['status']), $c['value']],
            $snapshot['checks']
        ));

        if (!$this->option('email') && !$this->option('alert')) {
            return self::SUCCESS;
        }

        // the monitor site emails every institute (nexora:monitor) instead
        if (\App\Services\System\MonitorSites::enabled()) {
            $this->info('This is the monitor site: nexora:monitor sends the emails.');

            return self::SUCCESS;
        }

        if (!SystemHealthMailer::to()) {
            $this->warn('NEXORA_MONITOR_EMAIL is empty: no email sent.');

            return self::SUCCESS;
        }

        if ($this->option('email')) {
            $this->info($mailer->sendReport() ? 'Report emailed to ' . SystemHealthMailer::to() : 'Report email failed (see the log).');
        }

        if ($this->option('alert')) {
            $sent = $mailer->alertProblems($snapshot);
            $this->info($sent ? 'Alert emailed: ' . implode(', ', array_column($sent, 'label')) : 'No new problems.');
        }

        return self::SUCCESS;
    }
}
