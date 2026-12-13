<?php

namespace App\Http\Controllers\Web\Payment;

use App\Http\Controllers\Controller;
use App\Models\PromotedClassSkip;
use App\Models\StudentClassEnrollment;
use App\Services\Branch\BranchAccessService;
use App\Support\PromotedEnrollments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Payment screen (web New Payment and the staff app): a promoted class's
 * previous class with months to pay. The cashier pays them, or skips them
 * all; then the new class is shown. Undo (web) brings the previous class back.
 */
class PromotedClassSkipController extends Controller
{
    public function __construct(private BranchAccessService $branchAccess) {}

    public function skip(Request $request, int $enrollment): JsonResponse
    {
        $old = StudentClassEnrollment::query()->find($enrollment);

        if (!$old || PromotedEnrollments::payableBefore($old) === null) {
            return response()->json(['status' => 'error', 'success' => false, 'message' => 'This is not a previous (promoted) class.'], 422);
        }

        if (!$this->branchAccess->canAccessBranch((int) $old->branch_id)) {
            return response()->json(['status' => 'error', 'success' => false, 'message' => 'You do not have access to this branch.'], 403);
        }

        $months = PromotedEnrollments::dueMonths($old);
        if ($months === []) {
            return response()->json(['status' => 'error', 'success' => false, 'message' => 'The previous class has no months to pay.'], 422);
        }

        PromotedClassSkip::query()->firstOrCreate(
            ['student_class_enrollment_id' => $old->id],
            ['student_id' => $old->student_id, 'months' => $months, 'user_id' => $request->user()?->id]
        );

        Log::info('Promoted class months skipped', ['enrollment_id' => $old->id, 'months' => $months, 'user_id' => $request->user()?->id]);

        return response()->json([
            'status' => 'success',
            'success' => true,
            'message' => 'Previous class months skipped: ' . implode(', ', $months) . '. The new class is shown now.',
        ]);
    }

    /** Web: bring the previous class (and its months) back */
    public function undo(Request $request, PromotedClassSkip $skip): JsonResponse
    {
        $old = $skip->enrollment;
        if ($old && !$this->branchAccess->canAccessBranch((int) $old->branch_id)) {
            return response()->json(['status' => 'error', 'success' => false, 'message' => 'You do not have access to this branch.'], 403);
        }

        Log::info('Promoted class skip undone', ['enrollment_id' => $skip->student_class_enrollment_id, 'user_id' => $request->user()?->id]);
        $skip->delete();

        return response()->json(['status' => 'success', 'success' => true, 'message' => 'The previous class is back with its months to pay.']);
    }
}
