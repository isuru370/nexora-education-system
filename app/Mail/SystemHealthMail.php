<?php

namespace App\Mail;

use App\Services\System\SystemHealthService;
use App\Support\InstituteInfo;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * System Health email to Nexora (services.nexora.monitor_email):
 * the daily report, or an alert with only the problems.
 */
class SystemHealthMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $health, public bool $onlyProblems = false)
    {
    }

    public function build()
    {
        $institute = InstituteInfo::name();
        $problems = app(SystemHealthService::class)->problems($this->health);
        $icon = ['ok' => '✅', 'warn' => '⚠️', 'fail' => '🔴'][$this->health['status']] ?? '';

        $title = $this->onlyProblems ? 'Alert' : 'Daily report';
        $subject = $this->onlyProblems
            ? "{$icon} [{$institute}] " . implode(', ', array_column($problems, 'label'))
            : "{$icon} [{$institute}] Daily report - " . (count($problems) ? count($problems) . ' to check' : 'all good');

        return $this->subject(mb_substr($subject, 0, 150))
            ->view('emails.system_health', [
                'health' => $this->health,
                'problems' => $problems,
                'onlyProblems' => $this->onlyProblems,
                'institute' => $institute,
                'title' => $title,
                'url' => route('system-health.index'),
            ]);
    }
}
