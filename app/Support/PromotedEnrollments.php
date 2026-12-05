<?php

namespace App\Support;

use App\Models\ClassPromotion;
use App\Models\StudentClassEnrollment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A student's place in a class that was promoted (Promote Class): the old
 * class and its enrollments are inactive from the start date, but the
 * months BEFORE the start month still belong to it. Those months (any old
 * month, no limit) can still be paid to the old class; the start month and
 * later are the new class's.
 */
class PromotedEnrollments
{
    /**
     * The first month the old enrollment can NOT be paid for (the promotion's
     * start month), or null when it is not the old place of a done promotion.
     */
    public static function payableBefore(StudentClassEnrollment $enrollment): ?Carbon
    {
        if ($enrollment->is_active) {
            return null;
        }

        $month = self::find((int) $enrollment->id, (int) $enrollment->student_class_id);

        return $month ? Carbon::parse($month) : null;
    }

    /**
     * The student's old (promoted) enrollments that can still be paid.
     *
     * @return Collection<int, StudentClassEnrollment>
     */
    public static function forStudent(int $studentId, array $with = []): Collection
    {
        $promotedClasses = ClassPromotion::query()
            ->where('status', ClassPromotion::DONE)
            ->pluck('from_class_id');

        if ($promotedClasses->isEmpty()) {
            return collect();
        }

        return StudentClassEnrollment::query()
            ->with($with)
            ->where('student_id', $studentId)
            ->where('is_active', false)
            ->whereIn('student_class_id', $promotedClasses)
            ->get()
            ->filter(fn (StudentClassEnrollment $e) => self::payableBefore($e) !== null)
            ->values();
    }

    private static function find(int $enrollmentId, int $classId): ?string
    {
        $promotions = ClassPromotion::query()
            ->where('status', ClassPromotion::DONE)
            ->where('from_class_id', $classId)
            ->orderByDesc('id')
            ->get(['id', 'start_date', 'changes']);

        foreach ($promotions as $promotion) {
            $ids = collect($promotion->changes['old_enrollments'] ?? [])->pluck('id')->map(fn ($id) => (int) $id);
            if ($ids->contains($enrollmentId)) {
                return Carbon::parse($promotion->start_date)->startOfMonth()->toDateString();
            }
        }

        return null;
    }

    /** The old class's last completed payment for a new (promoted) enrollment with none. */
    public static function previousLastPayment(StudentClassEnrollment $enrollment): ?object
    {
        $promotion = ClassPromotion::query()
            ->where('to_class_id', $enrollment->student_class_id)
            ->where('status', '!=', ClassPromotion::UNDONE)
            ->latest('id')
            ->first(['id', 'from_class_id', 'from_class_name']);

        if (!$promotion) {
            return null;
        }

        $payment = DB::table('payments as p')
            ->join('student_class_enrollments as e', 'e.id', '=', 'p.student_class_enrollment_id')
            ->where('e.student_class_id', $promotion->from_class_id)
            ->where('p.student_id', $enrollment->student_id)
            ->where('p.status', 'completed')
            ->whereNull('p.deleted_at')
            ->orderByDesc('p.payment_month')
            ->orderByDesc('p.paid_at')
            ->first(['p.*']);

        if ($payment) {
            $payment->class_name = $promotion->from_class_name;
        }

        return $payment;
    }
}
