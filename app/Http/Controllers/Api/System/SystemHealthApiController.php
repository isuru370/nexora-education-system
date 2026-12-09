<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Services\System\SystemHealthService;
use App\Support\InstituteInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/system-health (header X-Monitor-Key) - for the Nexora monitor
 * site (edu.nexorait.lk/nexora-monitor). Without the key (or when
 * NEXORA_MONITOR_KEY is not set) it does not exist (404).
 */
class SystemHealthApiController extends Controller
{
    public function show(Request $request, SystemHealthService $health): JsonResponse
    {
        $key = (string) config('services.nexora.monitor_key');
        $given = (string) $request->header('X-Monitor-Key', '');

        if ($key === '' || $given === '' || !hash_equals($key, $given)) {
            abort(404);
        }

        return response()->json(['institute' => InstituteInfo::name()] + $health->snapshot());
    }
}
