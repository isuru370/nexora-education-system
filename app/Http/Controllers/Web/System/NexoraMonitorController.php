<?php

namespace App\Http\Controllers\Web\System;

use App\Http\Controllers\Controller;
use App\Services\System\MonitorSites;
use App\Services\System\SystemHealthMailer;
use Illuminate\Http\Request;

/**
 * /nexora-monitor on the monitor site (edu.nexorait.lk): every institute on
 * one page. It has its own password (NEXORA_MONITOR_PASSWORD), not a user
 * login, because the demo account is a public Super Admin.
 * Not set up (no password or no sites) = 404.
 */
class NexoraMonitorController extends Controller
{
    private const SESSION_KEY = 'nexora_monitor_until';

    private const HOURS = 12;

    private function available(): void
    {
        abort_unless((string) config('services.nexora.monitor_password') !== '' && MonitorSites::enabled(), 404);
    }

    private function signedIn(Request $request): bool
    {
        return (int) $request->session()->get(self::SESSION_KEY, 0) > now()->timestamp;
    }

    public function index(Request $request, MonitorSites $monitor)
    {
        $this->available();

        if (!$this->signedIn($request)) {
            return response()->view('nexora-monitor.login')->header('X-Robots-Tag', 'noindex');
        }

        return response()->view('nexora-monitor.index', [
            'report' => $monitor->check(),
            'email' => SystemHealthMailer::to(),
        ])->header('X-Robots-Tag', 'noindex');
    }

    public function login(Request $request)
    {
        $this->available();

        $request->validate(['password' => ['required', 'string', 'max:200']]);

        if (!hash_equals((string) config('services.nexora.monitor_password'), (string) $request->input('password'))) {
            return back()->withErrors(['password' => 'Wrong password.']);
        }

        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, now()->addHours(self::HOURS)->timestamp);

        return redirect()->route('nexora-monitor.index');
    }

    public function logout(Request $request)
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('nexora-monitor.index');
    }

    public function send(Request $request, MonitorSites $monitor)
    {
        $this->available();
        abort_unless($this->signedIn($request), 403);

        if (!SystemHealthMailer::to()) {
            return back()->with('error', 'No email address set (NEXORA_MONITOR_EMAIL).');
        }

        return $monitor->sendReport()
            ? back()->with('success', 'Report emailed to ' . SystemHealthMailer::to() . '.')
            : back()->with('error', 'The email could not be sent. Check the MAIL_* settings.');
    }
}
