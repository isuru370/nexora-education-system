<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Nexora monitor: all institutes in one email (daily report or alert) */
class MonitorSitesMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<int, string> $alerts  empty = the daily report */
    public function __construct(public array $report, public array $alerts = [])
    {
    }

    public function build()
    {
        $counts = array_count_values(array_column($this->report['sites'], 'status'));
        $total = count($this->report['sites']);
        $bad = ($counts['down'] ?? 0) + ($counts['fail'] ?? 0) + ($counts['warn'] ?? 0);

        if ($this->alerts) {
            $subject = (str_contains(implode(' ', $this->alerts), '🔴') ? '🔴' : (str_contains(implode(' ', $this->alerts), '⚠️') ? '⚠️' : '🟢'))
                . ' Nexora alert: ' . strip_tags(preg_replace('/^\S+\s/u', '', $this->alerts[0]))
                . (count($this->alerts) > 1 ? ' (+' . (count($this->alerts) - 1) . ' more)' : '');
        } else {
            $subject = ($bad ? '⚠️' : '✅') . " Nexora daily report - {$total} institutes" . ($bad ? ", {$bad} to check" : ', all good');
        }

        return $this->subject(mb_substr($subject, 0, 150))
            ->view('emails.monitor_sites', [
                'report' => $this->report,
                'alerts' => $this->alerts,
                'url' => route('nexora-monitor.index'),
            ]);
    }
}
