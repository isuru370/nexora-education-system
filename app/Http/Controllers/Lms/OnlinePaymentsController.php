<?php

namespace App\Http\Controllers\Lms;

use App\Http\Controllers\Controller;
use App\Services\Lms\LmsMoney;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Finance → Online Payments (LMS): one month of this institute's online
 * money, read live from NexoraLMS. Shown on its own, never added to the
 * physical payments or teacher salaries. Feature "lms", Admin only.
 */
class OnlinePaymentsController extends Controller
{
    public function __invoke(Request $request, LmsMoney $lms): View
    {
        $month = (string) $request->query('month', '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || $month > now()->format('Y-m')) {
            $month = now()->format('Y-m');
        }

        return view('lms.online-payments', [
            'month' => $month,
            'monthLabel' => \Carbon\Carbon::createFromFormat('Y-m-d', $month . '-01')->format('F Y'),
            'result' => $lms->month($month, $request->boolean('refresh')),
            'lmsUrl' => rtrim((string) config('services.nexora.lms_url'), '/'),
        ]);
    }
}
