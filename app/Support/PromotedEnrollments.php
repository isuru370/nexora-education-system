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
 *
 * Payment screen: one row per promoted class. While the previous class has
 * months to pay (not paid, the student came to class that month, not
 * skipped), only the previous class is shown; then only the new one.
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

    /**
     * The previous class's months still to pay ('Y-m'): from the enrolled
     * month (or after the last paid month) to before the promotion, not paid,
     * with attendance in that month (no class that month = nothing to pay),
     * and not skipped. A free card / a class paid per day: none.
     *
     * @return array<int, string>
     */
    public static function dueMonths(StudentClassEnrollment $enrollment): array
    {
        $before = self::payableBefore($enrollment);
        if (!$before || $enrollment->is_free_card || PerDayFee::isPerDay($enrollment) || self::skip($enrollment)) {
            return [];
        }

        // every place of the student in that class (a fee option change makes a new row)
        $rows = StudentClassEnrollment::withTrashed()
            ->where('student_id', $enrollment->student_id)
            ->where('student_class_id', $enrollment->student_class_id)
            ->pluck('id');

        $paid = DB::table('payments')
            ->whereIn('student_class_enrollment_id', $rows)
            ->where('status', 'completed')
            ->whereNull('deleted_at')
            ->pluck('payment_month')
            ->map(fn ($m) => Carbon::parse($m)->format('Y-m'))
            ->unique();

        $start = Carbon::parse($enrollment->enrolled_at ?? $enrollment->created_at ?? $before)->startOfMonth();
        if ($paid->isNotEmpty()) {
            $start = $start->max(Carbon::parse($paid->max() . '-01')->addMonth());
        }

        $attended = DB::table('student_attendances')
            ->whereIn('student_class_enrollment_id', $rows)
            ->where('attended_at', '>=', $start->toDateString())
            ->where('attended_at', '<', $before->toDateString())
            ->pluck('attended_at')
            ->map(fn ($at) => Carbon::parse($at)->format('Y-m'))
            ->unique()
            ->flip();

        $due = [];
        for ($m = $start->copy(); $m->lt($before); $m->addMonth()) {
            $key = $m->format('Y-m');
            if (isset($attended[$key]) && !$paid->contains($key)) {
                $due[] = $key;
            }
        }

        return $due;
    }

    public static function skip(StudentClassEnrollment $enrollment): ?\App\Models\PromotedClassSkip
    {
        return \App\Models\PromotedClassSkip::query()->where('student_class_enrollment_id', $enrollment->id)->first();
    }

    /** The promotion that moved this old place, or null */
    public static function promotionOf(StudentClassEnrollment $enrollment): ?ClassPromotion
    {
        return ClassPromotion::query()
            ->where('status', ClassPromotion::DONE)
            ->where('from_class_id', $enrollment->student_class_id)
            ->orderByDesc('id')
            ->get()
            ->first(fn (ClassPromotion $p) => collect($p->changes['old_enrollments'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->contains((int) $enrollment->id));
    }

    /**
     * Payment screen: one row per promoted class. An old place with months
     * to pay hides the student's place in the new class; an old place with
     * nothing to pay is left out (the new class is shown).
     *
     * @param Collection<int, StudentClassEnrollment> $enrollments
     * @return Collection<int, StudentClassEnrollment>
     */
    public static function onePerClass(Collection $enrollments): Collection
    {
        $hide = [];

        foreach ($enrollments as $enrollment) {
            if ($enrollment->is_active || self::payableBefore($enrollment) === null) {
                continue;
            }

            if (self::dueMonths($enrollment) === []) {
                $hide[] = (int) $enrollment->id;
                continue;
            }

            $toClass = self::promotionOf($enrollment)?->to_class_id;
            foreach ($enrollments as $other) {
                if ($toClass && $other->is_active && (int) $other->student_class_id === (int) $toClass) {
                    $hide[] = (int) $other->id;
                }
            }
        }

        return $enrollments->reject(fn ($e) => in_array((int) $e->id, $hide, true))->values();
    }

    /**
     * The skip shown on the new class's row (for Undo): the skipped previous
     * place of this student whose promotion went to this class.
     */
    public static function skipForNewClass(StudentClassEnrollment $enrollment): ?\App\Models\PromotedClassSkip
    {
        if (!$enrollment->is_active) {
            return null;
        }

        $fromClasses = ClassPromotion::query()
            ->where('status', ClassPromotion::DONE)
            ->where('to_class_id', $enrollment->student_class_id)
            ->pluck('from_class_id');

        if ($fromClasses->isEmpty()) {
            return null;
        }

        return \App\Models\PromotedClassSkip::query()
            ->with(['enrollment.studentClass:id,class_name', 'user:id,name'])
            ->where('student_id', $enrollment->student_id)
            ->whereHas('enrollment', fn ($q) => $q->whereIn('student_class_id', $fromClasses))
            ->latest('id')
            ->first();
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
