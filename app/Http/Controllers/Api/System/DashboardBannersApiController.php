<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Services\System\MonitorSites;
use App\Support\DashboardBanners;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Monitor site only: the dashboard banners for one institute
 * (?site=<host>, header X-Monitor-Key). Anywhere else, or a wrong key = 404.
 */
class DashboardBannersApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $key = (string) config('services.nexora.monitor_key');
        $given = (string) $request->header('X-Monitor-Key', '');

        if (!MonitorSites::enabled() || $key === '' || $given === '' || !hash_equals($key, $given)) {
            abort(404);
        }

        return response()->json(['banners' => DashboardBanners::feedFor((string) $request->query('site', ''))]);
    }
}
