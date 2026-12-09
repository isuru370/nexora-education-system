<?php

namespace App\Console\Commands;

use App\Services\System\MonitorSites;
use App\Services\System\SystemHealthMailer;
use Illuminate\Console\Command;

/**
 * Monitor site only (NEXORA_MONITOR_SITES): every institute.
 *   nexora:monitor          print every institute
 *   nexora:monitor --email  one email with every institute (8:00 AM)
 *   nexora:monitor --alert  email down / back up / new problems (every 5 min)
 */
class MonitorSitesCommand extends Command
{
    protected $signature = 'nexora:monitor {--email : Email the report} {--alert : Email new problems only}';

    protected $description = 'Check every institute (NEXORA_MONITOR_SITES) and email NEXORA_MONITOR_EMAIL';

    public function handle(MonitorSites $monitor): int
    {
        if (!MonitorSites::enabled()) {
            $this->info('NEXORA_MONITOR_SITES is empty: nothing to check.');

            return self::SUCCESS;
        }

        $report = $monitor->check();

        $this->table(['Institute', 'Status', 'Backup', 'Note'], array_map(fn ($s) => [
            $s['name'],
            strtoupper($s['status']),
            collect($s['health']['checks'] ?? [])->firstWhere('key', 'backup')['value'] ?? '-',
            $s['detail'] ?? implode(', ', array_column($s['problems'], 'label')),
        ], $report['sites']));

        if (($this->option('email') || $this->option('alert')) && !SystemHealthMailer::to()) {
            $this->warn('NEXORA_MONITOR_EMAIL is empty: no email sent.');

            return self::SUCCESS;
        }

        if ($this->option('email')) {
            $this->info($monitor->sendReport($report) ? 'Report emailed.' : 'Report email failed (see the log).');
        }

        if ($this->option('alert')) {
            $lines = $monitor->alert($report);
            $this->info($lines ? "Alert emailed:\n" . implode("\n", $lines) : 'No new problems.');
        }

        return self::SUCCESS;
    }
}
