<?php

namespace App\Http\Controllers\Web\StudentDisplay;

use App\Http\Controllers\Controller;
use App\Services\Web\StudentDisplay\StudentDisplayCard;
use App\Support\InstituteInfo;
use App\Support\StudentDisplay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Student Display (/display): open on a tablet logged in with the cashier's
 * account. It shows the student the cashier scans / pays (app or web).
 */
class StudentDisplayController extends Controller
{
    public function index()
    {
        return view('student-display.index', [
            'institute' => InstituteInfo::toArray(),
            'showSeconds' => StudentDisplay::SHOW_SECONDS,
        ]);
    }

    /**
     * The display asks with the last number it showed (?seq=); a card comes
     * back only when there is a newer student.
     */
    public function feed(Request $request, StudentDisplayCard $card): JsonResponse
    {
        $entry = StudentDisplay::latest((int) $request->user()->id);
        $seq = (int) ($entry['seq'] ?? 0);

        if (!$entry || $seq === (int) $request->query('seq', -1)) {
            return response()->json(['seq' => $seq, 'card' => null]);
        }

        // an old student (e.g. the tablet was off) is not shown again
        if (Carbon::parse($entry['at'])->lt(now()->subSeconds(StudentDisplay::SHOW_SECONDS))) {
            return response()->json(['seq' => $seq, 'card' => null]);
        }

        return response()->json(['seq' => $seq, 'card' => $card->build($entry)]);
    }
}
