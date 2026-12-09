<?php

namespace App\Http\Controllers\Web\System;

use App\Http\Controllers\Controller;
use App\Services\System\SystemHealthMailer;
use App\Services\System\SystemHealthService;

/** Super Admin > System Health */
class SystemHealthController extends Controller
{
    public function index(SystemHealthService $health)
    {
        return view('system-health.index', [
            'health' => $health->snapshot(),
            'email' => SystemHealthMailer::to(),
        ]);
    }

    public function send(SystemHealthMailer $mailer)
    {
        if (!SystemHealthMailer::to()) {
            return back()->with('error', 'No email address set (NEXORA_MONITOR_EMAIL).');
        }

        return $mailer->sendReport()
            ? back()->with('success', 'Report emailed to ' . SystemHealthMailer::to() . '.')
            : back()->with('error', 'The email could not be sent. Check the MAIL_* settings (Laravel Logs).');
    }
}
