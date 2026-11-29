<?php

namespace App\Support;

use App\Models\ClassSchedule;
use App\Models\Payment;
use App\Models\StudentClass;
use App\Models\StudentClassEnrollment;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Per class day payments (Payment Rules > "Per class day payments", and the
 * class's Payment type = Per class day).
 *
 * The student pays for each day the class is held, not for the month. The
 * fee of one day is the class's fee option (Normal 250 / Half 125 / Free 0);
 * there is no hall fee and no multi-class discount.
 *
 * The days of a month are the class's schedules (class + fee category) in
 * that month:
 *   cancelled  the class was cancelled: nothing to pay
 *   absent     a past day the student did not attend: nothing to pay
 *   paid       paid (a payment for that day)
 *   due        today, or a past day the student attended: to pay
 *   upcoming   a later day: can be paid in advance
 * The month is paid when every day to pay (due + upcoming + paid) is paid.
 */
final class PerDayFee
{
    public const MONTHLY = 'monthly';
    public const PER_DAY = 'per_day';

    public const CANCELLED = 'cancelled';
    public const ABSENT = 'absent';
    public const PAID = 'paid';
    public const DUE = 'due';
    public const UPCOMING = 'upcoming';

    /** @var array<int, string> class id => payment type (one request) */
    private static array $types = [];

    /** Payment Rules switch: classes may be paid per day. */
    public static function enabled(): bool
    {
        return PaymentRules::all()['per_day'] ?? false;
    }

    public static function forgetTypes(): void
    {
        self::$types = [];
    }

    /** Is this class paid per class day? */
    public static function isPerDay(StudentClassEnrollment|StudentClass|int|null $class): bool
    {
        if ($class === null || !self::enabled()) {
            return false;
        }

        if ($class instanceof StudentClass) {
            return $class->payment_type === self::PER_DAY;
        }

        $id = $class instanceof StudentClassEnrollment ? (int) $class->student_class_id : (int) $class;
        if ($class instanceof StudentClassEnrollment && $class->relationLoaded('studentClass') && $class->studentClass) {
            return $class->studentClass->payment_type === self::PER_DAY;
        }

        self::$types[$id] ??= (string) (StudentClass::query()->whereKey($id)->value('payment_type') ?? self::MONTHLY);

        return self::$types[$id] === self::PER_DAY;
    }

    /** Fee of one class day: the fee option (0 for a free card). */
    public static function dayFee(StudentClassEnrollment $enrollment): float
    {
        return $enrollment->is_free_card ? 0.0 : round(max((float) $enrollment->final_fee, 0), 2);
    }

    /** Enrollment ids of the same student + class + category (a fee option change makes a new row). */
    public static function groupEnrollmentIds(StudentClassEnrollment $enrollment): array
    {
        return StudentClassEnrollment::withTrashed()
            ->where('student_id', $enrollment->student_id)
            ->where('student_class_id', $enrollment->student_class_id)
            ->where('class_category_fee_id', $enrollment->class_category_fee_id)
            ->pluck('id')
            ->all();
    }

    /**
     * The class days of a month and what each one is for this student.
     *
     * @return list<array{schedule_id: int, date: string, label: string, status: string}>
     */
    public static function days(StudentClassEnrollment $enrollment, CarbonInterface $month): array
    {
        $start = Carbon::parse($month)->startOfMonth();

        $schedules = ClassSchedule::query()
            ->where('student_class_id', $enrollment->student_class_id)
            ->where('class_category_fee_id', $enrollment->class_category_fee_id)
            ->whereBetween('class_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->orderBy('class_date')
            ->orderBy('start_time')
            ->get(['id', 'class_date', 'start_time', 'status', 'is_active']);

        if ($schedules->isEmpty()) {
            return [];
        }

        $ids = $schedules->pluck('id')->all();

        $paid = Payment::query()
            ->whereIn('student_class_enrollment_id', self::groupEnrollmentIds($enrollment))
            ->whereIn('class_schedule_id', $ids)
            ->where('status', 'completed')
            ->pluck('class_schedule_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $attended = DB::table('student_attendances')
            ->where('student_id', $enrollment->student_id)
            ->whereIn('class_schedule_id', $ids)
            ->pluck('class_schedule_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $today = Carbon::today();

        return $schedules->map(function (ClassSchedule $schedule) use ($paid, $attended, $today) {
            $date = Carbon::parse($schedule->class_date)->startOfDay();

            $status = match (true) {
                in_array((int) $schedule->id, $paid, true) => self::PAID,
                $schedule->status === 'cancelled' || !$schedule->is_active => self::CANCELLED,
                $date->lt($today) && !in_array((int) $schedule->id, $attended, true) => self::ABSENT,
                $date->gt($today) => self::UPCOMING,
                default => self::DUE,
            };

            return [
                'schedule_id' => (int) $schedule->id,
                'date' => $date->toDateString(),
                'label' => $date->format('D, j M'),
                'status' => $status,
            ];
        })->values()->all();
    }

    /**
     * A month of a per-day class for one student.
     *
     * @return array{fee: float, days: array, to_pay: int, paid: int, payable: float, paid_amount: float, complete: bool}
     */
    public static function month(StudentClassEnrollment $enrollment, CarbonInterface $month): array
    {
        $days = self::days($enrollment, $month);
        $fee = self::dayFee($enrollment);

        $toPay = count(array_filter($days, fn ($d) => in_array($d['status'], [self::PAID, self::DUE, self::UPCOMING], true)));
        $paid = count(array_filter($days, fn ($d) => $d['status'] === self::PAID));

        return [
            'fee' => $fee,
            'days' => $days,
            'to_pay' => $toPay,
            'paid' => $paid,
            'payable' => round($fee * $toPay, 2),
            'paid_amount' => round($fee * $paid, 2),
            'complete' => $toPay > 0 && $paid >= $toPay,
        ];
    }

    /**
     * Check the days asked to be paid: days of this month that can be paid
     * and are not paid yet.
     *
     * @param  int[]  $scheduleIds
     * @return list<array{schedule_id: int, date: string, label: string, status: string}>
     */
    public static function payableDays(StudentClassEnrollment $enrollment, CarbonInterface $month, array $scheduleIds): array
    {
        $scheduleIds = array_values(array_unique(array_map('intval', $scheduleIds)));
        if ($scheduleIds === []) {
            throw new \InvalidArgumentException('Choose the class day(s) to pay.');
        }

        $days = collect(self::days($enrollment, $month))->keyBy('schedule_id');
        $chosen = [];

        foreach ($scheduleIds as $id) {
            $day = $days->get($id);

            if (!$day) {
                throw new \InvalidArgumentException('That class day is not in this month.');
            }

            if ($day['status'] === self::PAID) {
                throw new \RuntimeException('Payment already completed for ' . $day['label'] . '.');
            }

            if (in_array($day['status'], [self::CANCELLED, self::ABSENT], true)) {
                throw new \InvalidArgumentException('Nothing to pay for ' . $day['label'] . ' (' . $day['status'] . ').');
            }

            $chosen[] = $day;
        }

        return $chosen;
    }
}
