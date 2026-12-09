<?php

namespace App\Services\System;

use App\Mail\SystemHealthMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the System Health emails to services.nexora.monitor_email
 * (NEXORA_MONITOR_EMAIL; empty = no emails).
 */
class SystemHealthMailer
{
    public function __construct(protected SystemHealthService $health)
    {
    }

    public static function to(): ?string
    {
        $to = trim((string) config('services.nexora.monitor_email'));

        return $to !== '' ? $to : null;
    }

    /** The full report (every morning, or "Send report email now") */
    public function sendReport(): bool
    {
        return $this->send($this->health->snapshot(), false);
    }

    /**
     * Problems only: each problem is emailed once a day (a new problem, or
     * one that got worse, is emailed at once). Returns the problems emailed.
     */
    public function alertProblems(?array $snapshot = null): array
    {
        $snapshot ??= $this->health->snapshot();

        $new = array_values(array_filter(
            $this->health->problems($snapshot),
            fn ($check) => Cache::add('nexora:health_alert:' . now()->toDateString() . ':' . $check['key'] . ':' . $check['status'], true, now()->addDay())
        ));

        if (!$new) {
            return [];
        }

        $snapshot['checks'] = array_values(array_filter($snapshot['checks'], fn ($c) => in_array($c['key'], array_column($new, 'key'), true)));

        return $this->send($snapshot, true) ? $new : [];
    }

    private function send(array $snapshot, bool $onlyProblems): bool
    {
        $to = self::to();
        if (!$to) {
            return false;
        }

        try {
            Mail::to($to)->send(new SystemHealthMail($snapshot, $onlyProblems));

            return true;
        } catch (Throwable $e) {
            Log::error('System health email failed', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
