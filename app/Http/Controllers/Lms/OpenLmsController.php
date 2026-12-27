<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * Admin menu "Online classes (LMS)": opens this institute's NexoraLMS admin
 * (NEXORA_LMS_URL/manage). Feature "lms" only.
 */
class OpenLmsController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        $url = rtrim((string) config('services.nexora.lms_url'), '/');
        abort_if($url === '' || ! str_starts_with($url, 'https://') && ! str_starts_with($url, 'http://'), 404);

        return redirect()->away($url.'/manage');
    }
}
