<?php

namespace App\Http\Controllers\Web\System;

use App\Http\Controllers\Controller;
use App\Services\System\SystemHealthMailer;
use App\Services\System\SystemHealthService;

/** Super Admin > System Health */
class SystemHealthController extends Controller
{
    /** NEXORA_HEALTH_PAGE=false (the public demo site): no page */
    private function available(): void
    {
        abort_unless((bool) config('services.nexora.health_page'), 404);
    }

    public function index(SystemHealthService $health)
    {
        $this->available();

        return view('system-health.index', [
            'health' => $health->snapshot(),
            'email' => SystemHealthMailer::to(),
        ]);
    }

    public function send(SystemHealthMailer $mailer)
    {
        $this->available();

        if (!SystemHealthMailer::to()) {
            return back()->with('error', 'No email address set (NEXORA_MONITOR_EMAIL).');
        }

        return $mailer->sendReport()
            ? back()->with('success', 'Report emailed to ' . SystemHealthMailer::to() . '.')
            : back()->with('error', 'The email could not be sent. Check the MAIL_* settings (Laravel Logs).');
    }
}
