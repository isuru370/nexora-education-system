<?php

namespace App\Services\Web\Attendance;

use App\Models\StudentClass;
use App\Models\StudentClassEnrollment;
use App\Models\ClassSchedule;
use App\Models\StudentAttendance;
use App\Support\MonthFee;
use App\Support\PaymentRules;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MonthlyClassAttendanceReportService
{
    /** no class attended this month, so no fee is taken (Payment Rules) */
    public const NO_ATTENDANCE = 'noattend';

    /** no fee option on the enrollment: nothing to pay is not "paid" */
    public const NO_FEE = 'nofee';

    public const FEE_LABELS = [
        MonthFee::PAID => 'Paid',
        MonthFee::PARTIAL => 'Partly paid',
        MonthFee::UNPAID => 'Unpaid',
        MonthFee::FREE_CARD => 'Free card',
        self::NO_ATTENDANCE => 'No attendance',
        self::NO_FEE => 'No fee set',
    ];

    /**
     * Generate monthly class attendance report.
     *
     * Structure:
     * Class
     *   └── Category
     *        └── Students
     */
    /**
     * @param  int|null  $classId  one class only
     * @param  int|null  $categoryFeeId  one category (class_category_fee) of that class only
     * @param  Collection|null  $branchIds  only these branches (null = all)
     */
    public function generate(string $month, ?int $classId = null, ?int $categoryFeeId = null, ?Collection $branchIds = null): array
    {
        $branchIds = $branchIds?->map(fn ($id) => (int) $id)->values();

        $selectedMonth = Carbon::parse($month)->startOfMonth();

        $monthStart = $selectedMonth
            ->copy()
            ->startOfMonth()
            ->toDateString();

        $monthEnd = $selectedMonth
            ->copy()
            ->endOfMonth()
            ->toDateString();

        /*
        |--------------------------------------------------------------------------
        | 1. Get all completed class schedules for selected month
        |--------------------------------------------------------------------------
        */

        $schedules = ClassSchedule::query()
            ->whereBetween('class_date', [
                $monthStart,
                $monthEnd
            ])
            ->where('status', 'completed')
            ->where('is_active', true)
            // inactive classes are not in the report
            ->whereHas('studentClass', fn ($query) => $query->where('is_active', true))
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when($classId, fn ($query) => $query->where('student_class_id', $classId))
            ->when($categoryFeeId, fn ($query) => $query->where('class_category_fee_id', $categoryFeeId))
            ->with([
                'studentClass',
                'classCategoryFee.category',
            ])
            ->orderBy('class_date')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | 2. Get enrollments valid during selected month
        |--------------------------------------------------------------------------
        |
        | Student must have been enrolled before or during the month,
        | and must not have left before the month started.
        |
        */

        $enrollments = StudentClassEnrollment::query()
            ->whereHas('studentClass', fn ($query) => $query->where('is_active', true)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds)))
            ->when($classId, fn ($query) => $query->where('student_class_id', $classId))
            ->when($categoryFeeId, fn ($query) => $query->where('class_category_fee_id', $categoryFeeId))
            ->whereDate('enrolled_at', '<=', $monthEnd)
            ->where(function ($query) use ($monthStart) {
                $query->whereNull('left_at')
                    ->orWhereDate('left_at', '>=', $monthStart);
            })
            ->with([
                'student',
                'studentClass',
                'classCategoryFee.category',
            ])
            ->get();

        /*
        |--------------------------------------------------------------------------
        | 3. Get attendance records for selected month
        |--------------------------------------------------------------------------
        */

        $attendances = StudentAttendance::query()
            ->whereBetween(
                'attended_at',
                [
                    $selectedMonth
                        ->copy()
                        ->startOfMonth()
                        ->startOfDay(),

                    $selectedMonth
                        ->copy()
                        ->endOfMonth()
                        ->endOfDay(),
                ]
            )
            ->when($classId, fn ($query) => $query->whereIn(
                'student_class_enrollment_id',
                StudentClassEnrollment::query()->where('student_class_id', $classId)->select('id')
            ))
            ->when($branchIds !== null && !$classId, fn ($query) => $query->whereIn(
                'student_class_enrollment_id',
                StudentClassEnrollment::query()
                    ->whereIn('student_class_id', StudentClass::query()->whereIn('branch_id', $branchIds)->select('id'))
                    ->select('id')
            ))
            ->with([
                'student',
                'classSchedule',
            ])
            ->get();

        /*
        |--------------------------------------------------------------------------
        | 4. Group attendance by enrollment
        |--------------------------------------------------------------------------
        */

        $attendanceByEnrollment = $attendances
            ->groupBy('student_class_enrollment_id');

        /*
        |--------------------------------------------------------------------------
        | 5. Group schedules by Class + Category Fee
        |--------------------------------------------------------------------------
        */

        $schedulesByClassCategory = $schedules
            ->groupBy(function ($schedule) {
                return $schedule->student_class_id . '_'
                    . $schedule->class_category_fee_id;
            });

        /*
        |--------------------------------------------------------------------------
        | 6. Group enrollments by Class + Category Fee
        |--------------------------------------------------------------------------
        */

        $enrollmentsByClassCategory = $enrollments
            ->groupBy(function ($enrollment) {
                return $enrollment->student_class_id . '_'
                    . $enrollment->class_category_fee_id;
            });

        /*
        |--------------------------------------------------------------------------
        | 7. Build report
        |--------------------------------------------------------------------------
        */

        $classes = StudentClass::query()
            // inactive classes are not in the report
            ->where('is_active', true)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when($classId, fn ($query) => $query->where('id', $classId))
            ->whereHas('enrollments', function ($query) use (
                $monthStart,
                $monthEnd,
                $categoryFeeId
            ) {
                $query
                    ->when($categoryFeeId, fn ($q) => $q->where('class_category_fee_id', $categoryFeeId))
                    ->whereDate('enrolled_at', '<=', $monthEnd)
                    ->where(function ($q) use ($monthStart) {
                        $q->whereNull('left_at')
                            ->orWhereDate(
                                'left_at',
                                '>=',
                                $monthStart
                            );
                    });
            })
            ->with([
                'teacher',
                'grade',

                'enrollments' => function ($query) use (
                    $monthStart,
                    $monthEnd,
                    $categoryFeeId
                ) {
                    $query
                        ->when($categoryFeeId, fn ($q) => $q->where('class_category_fee_id', $categoryFeeId))
                        ->whereDate('enrolled_at', '<=', $monthEnd)
                        ->where(function ($q) use ($monthStart) {
                            $q->whereNull('left_at')
                                ->orWhereDate(
                                    'left_at',
                                    '>=',
                                    $monthStart
                                );
                        })
                        ->with([
                            'student',
                            'classCategoryFee.category',
                            'classCategoryFeeOption',
                            // this month's fee: completed payments FOR the month (any paid day)
                            'payments' => fn ($payments) => $payments
                                ->where('status', 'completed')
                                ->whereBetween('payment_month', [$monthStart, $monthEnd])
                                ->with('splitSnapshot:id,payment_id,hall_fee,teacher_amount'),
                        ]);
                },
            ])
            ->orderBy('class_name')
            ->get();

        $reportClasses = [];
        $hallFeeNow = MonthFee::hallFeeCache();
        $noAttendanceRule = PaymentRules::noAttendance();

        foreach ($classes as $class) {

            /*
            |--------------------------------------------------------------------------
            | Group class enrollments by Category Fee
            |--------------------------------------------------------------------------
            */

            $categoryGroups = $class->enrollments
                ->groupBy('class_category_fee_id');

            $categories = [];

            foreach ($categoryGroups as $categoryFeeId => $categoryEnrollments) {

                $firstEnrollment = $categoryEnrollments->first();

                if (!$firstEnrollment) {
                    continue;
                }

                $categoryFee = $firstEnrollment->classCategoryFee;

                $category = optional($categoryFee)->category;

                if (!$category) {
                    continue;
                }

                /*
                |--------------------------------------------------------------------------
                | Completed class days for this category
                |--------------------------------------------------------------------------
                */

                $categorySchedules = $schedulesByClassCategory->get(
                    $class->id . '_' . $categoryFeeId,
                    collect()
                );

                /*
                |--------------------------------------------------------------------------
                | Only unique completed class dates
                |--------------------------------------------------------------------------
                */

                $classDays = $categorySchedules
                    ->pluck('class_date')
                    ->map(function ($date) {
                        return Carbon::parse($date)->format('Y-m-d');
                    })
                    ->unique()
                    ->values();

                $classDayCount = $classDays->count();

                /*
                |--------------------------------------------------------------------------
                | Students
                |--------------------------------------------------------------------------
                */

                $students = [];

                foreach ($categoryEnrollments as $enrollment) {

                    $student = $enrollment->student;

                    if (!$student) {
                        continue;
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Student's valid class days
                    |--------------------------------------------------------------------------
                    |
                    | If student joined during the month, don't count previous
                    | class days as absences.
                    |
                    */

                    $enrollmentStart = Carbon::parse(
                        $enrollment->enrolled_at
                    )->startOfDay();

                    $enrollmentEnd = $enrollment->left_at
                        ? Carbon::parse($enrollment->left_at)->endOfDay()
                        : $selectedMonth
                            ->copy()
                            ->endOfMonth()
                            ->endOfDay();

                    $studentClassDays = $categorySchedules
                        ->filter(function ($schedule) use (
                            $enrollmentStart,
                            $enrollmentEnd
                        ) {
                            $date = Carbon::parse(
                                $schedule->class_date
                            );

                            return $date->between(
                                $enrollmentStart
                                    ->copy()
                                    ->startOfDay(),

                                $enrollmentEnd
                                    ->copy()
                                    ->endOfDay()
                            );
                        })
                        ->pluck('class_date')
                        ->map(function ($date) {
                            return Carbon::parse($date)->format('Y-m-d');
                        })
                        ->unique()
                        ->values();

                    $studentClassDayCount = $studentClassDays->count();

                    /*
                    |--------------------------------------------------------------------------
                    | Attendance
                    |--------------------------------------------------------------------------
                    */

                    $studentAttendance = $attendanceByEnrollment->get(
                        $enrollment->id,
                        collect()
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Count only attendance belonging to this category
                    |--------------------------------------------------------------------------
                    */

                    $attendedDays = $studentAttendance
                        ->filter(function ($attendance) use (
                            $studentClassDays,
                            $categoryFeeId
                        ) {
                            $schedule = $attendance->classSchedule;

                            if (!$schedule) {
                                return false;
                            }

                            if (
                                (int) $schedule->class_category_fee_id
                                !== (int) $categoryFeeId
                            ) {
                                return false;
                            }

                            $date = Carbon::parse(
                                $schedule->class_date
                            )->format('Y-m-d');

                            return $studentClassDays->contains($date);
                        })
                        ->pluck('class_schedule_id')
                        ->unique()
                        ->count();

                    // Day by day: P = came, A = absent, '' = not in the class that day
                    $attendedDates = $studentAttendance
                        ->map(fn ($attendance) => $attendance->classSchedule)
                        ->filter(fn ($schedule) => $schedule
                            && (int) $schedule->class_category_fee_id === (int) $categoryFeeId)
                        ->map(fn ($schedule) => Carbon::parse($schedule->class_date)->format('Y-m-d'))
                        ->unique()
                        ->flip();

                    $days = $classDays
                        ->mapWithKeys(fn ($date) => [
                            $date => !$studentClassDays->contains($date)
                                ? ''
                                : (isset($attendedDates[$date]) ? 'P' : 'A'),
                        ])
                        ->all();

                    $absentDays = max(
                        $studentClassDayCount - $attendedDays,
                        0
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Attendance Percentage
                    |--------------------------------------------------------------------------
                    */

                    $attendancePercentage =
                        $studentClassDayCount > 0
                            ? round(
                                (
                                    $attendedDays /
                                    $studentClassDayCount
                                ) * 100,
                                2
                            )
                            : 0;

                    /*
                    |--------------------------------------------------------------------------
                    | New Student
                    |--------------------------------------------------------------------------
                    */

                    $enrolledAt = $enrollment->enrolled_at
                        ? Carbon::parse($enrollment->enrolled_at)
                        : null;

                    $isNewStudent = $enrolledAt
                        ? $enrolledAt->between(
                            $selectedMonth
                                ->copy()
                                ->startOfMonth(),

                            $selectedMonth
                                ->copy()
                                ->endOfMonth()
                        )
                        : false;

                    /*
                    |--------------------------------------------------------------------------
                    | Student Report
                    |--------------------------------------------------------------------------
                    */

                    $students[] = [
                        'student_id' => $student->id,

                        'student_custom_id' =>
                            $student->custom_id,

                        'student_name' =>
                            $student->initial_name,

                        'class_days' =>
                            $studentClassDayCount,

                        'attended' =>
                            $attendedDays,

                        'absent' =>
                            $absentDays,

                        'attendance_percentage' =>
                            $attendancePercentage,

                        'is_new_student' =>
                            $isNewStudent,

                        'days' => $days,

                        'enrolled_at' =>
                            $enrolledAt
                                ? $enrolledAt->format('Y-m-d')
                                : null,
                    ];

                    // this month's fee (Paid / Unpaid / Free card / No attendance / No fee set)
                    $students[array_key_last($students)] += $this->monthFee(
                        $enrollment, $class, $selectedMonth, $hallFeeNow($enrollment), $attendedDays, $noAttendanceRule
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Category Summary
                |--------------------------------------------------------------------------
                */

                $totalStudents = count($students);

                $newStudents = collect($students)
                    ->where('is_new_student', true)
                    ->count();

                $totalClassDays = collect($students)
                    ->sum('class_days');

                $totalAttended = collect($students)
                    ->sum('attended');

                $totalAbsent = collect($students)
                    ->sum('absent');

                $attendanceRate = $totalClassDays > 0
                    ? round(
                        (
                            $totalAttended /
                            $totalClassDays
                        ) * 100,
                        2
                    )
                    : 0;

                $studentRows = collect($students);
                $fees = [
                    'month_short' => $selectedMonth->format('M'),
                    'collected' => round((float) $studentRows->sum('fee_paid'), 2),
                    // came to class, but the month is not (fully) paid
                    'came_not_paid' => $studentRows
                        ->filter(fn ($row) => in_array($row['fee_status'], [MonthFee::UNPAID, MonthFee::PARTIAL], true) && $row['attended'] > 0)
                        ->count(),
                ];
                foreach ([MonthFee::PAID, MonthFee::PARTIAL, MonthFee::UNPAID, MonthFee::FREE_CARD, self::NO_ATTENDANCE, self::NO_FEE] as $status) {
                    $fees[$status] = $studentRows->where('fee_status', $status)->count();
                }

                $categories[] = [
                    'fees' => $fees,

                    'category_id' =>
                        $category->id,

                    'category_name' =>
                        $category->category_name,

                    'category_fee_id' => (int) $categoryFeeId,

                    'dates' => $classDays->all(),

                    'total_students' =>
                        $totalStudents,

                    'new_students' =>
                        $newStudents,

                    'class_days' =>
                        $classDayCount,

                    'total_attended' =>
                        $totalAttended,

                    'total_absent' =>
                        $totalAbsent,

                    'attendance_rate' =>
                        $attendanceRate,

                    'students' =>
                        $students,
                ];
            }

            /*
            |--------------------------------------------------------------------------
            | Skip classes without categories/students
            |--------------------------------------------------------------------------
            */

            if (empty($categories)) {
                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | Class Summary
            |--------------------------------------------------------------------------
            */

            $classTotalStudents = collect($categories)
                ->sum('total_students');

            $classNewStudents = collect($categories)
                ->sum('new_students');

            $classTotalAttended = collect($categories)
                ->sum('total_attended');

            $classTotalAbsent = collect($categories)
                ->sum('total_absent');

            $classTotalDays = collect($categories)
                ->sum(function ($category) {
                    return $category['class_days']
                        * $category['total_students'];
                });

            $classAttendanceRate = $classTotalDays > 0
                ? round(
                    (
                        $classTotalAttended /
                        $classTotalDays
                    ) * 100,
                    2
                )
                : 0;

            /*
            |--------------------------------------------------------------------------
            | Class Report
            |--------------------------------------------------------------------------
            */

            $reportClasses[] = [
                'class_id' =>
                    $class->id,

                'class_name' =>
                    $class->class_name,

                'grade_name' =>
                    optional($class->grade)->grade_name ?: '',

                'teacher_name' =>
                    optional($class->teacher)->initials ?: '',

                'total_students' =>
                    $classTotalStudents,

                'new_students' =>
                    $classNewStudents,

                'class_days' =>
                    $classTotalDays,

                'total_attended' =>
                    $classTotalAttended,

                'total_absent' =>
                    $classTotalAbsent,

                'attendance_rate' =>
                    $classAttendanceRate,

                'categories' =>
                    $categories,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Overall Summary
        |--------------------------------------------------------------------------
        */

        $summary = [
            'total_classes' =>
                count($reportClasses),

            'total_students' =>
                collect($reportClasses)
                    ->sum('total_students'),

            'new_students' =>
                collect($reportClasses)
                    ->sum('new_students'),

            'total_attended' =>
                collect($reportClasses)
                    ->sum('total_attended'),

            'total_absent' =>
                collect($reportClasses)
                    ->sum('total_absent'),
        ];

        /*
        |--------------------------------------------------------------------------
        | Overall Attendance Rate
        |--------------------------------------------------------------------------
        */

        $overallPossibleAttendance =
            $summary['total_attended']
            + $summary['total_absent'];

        $summary['attendance_rate'] =
            $overallPossibleAttendance > 0
                ? round(
                    (
                        $summary['total_attended'] /
                        $overallPossibleAttendance
                    ) * 100,
                    2
                )
                : 0;

        /*
        |--------------------------------------------------------------------------
        | Final Report
        |--------------------------------------------------------------------------
        */

        return [
            'month' =>
                $selectedMonth->format('Y-m'),

            'month_name' =>
                $selectedMonth->format('F Y'),

            'summary' =>
                $summary,

            'classes' =>
                $reportClasses,
        ];
    }

    /**
     * The month's fee of one enrollment: status, paid for the month, paid on.
     */
    protected function monthFee(StudentClassEnrollment $enrollment, StudentClass $class, Carbon $month, float $hallFee, int $attended, bool $noAttendanceRule): array
    {
        $enrollment->setRelation('studentClass', $class);
        $payments = $enrollment->relationLoaded('payments') ? $enrollment->payments : collect();

        $fee = MonthFee::forEnrollment($enrollment, $payments, $hallFee, $month);
        $status = $fee['status'];

        if ($status === MonthFee::PAID && $fee['paid'] <= 0 && $fee['payable'] <= 0 && !$enrollment->classCategoryFeeOption) {
            $status = self::NO_FEE;
        } elseif ($status === MonthFee::UNPAID && $noAttendanceRule && $attended === 0) {
            $status = self::NO_ATTENDANCE;
        }

        return [
            'fee_status' => $status,
            'fee_label' => self::FEE_LABELS[$status] ?? ucfirst($status),
            'fee_payable' => $fee['payable'],
            'fee_paid' => $fee['paid'],
            'fee_paid_on' => $payments
                ->pluck('paid_at')
                ->filter()
                ->map(fn ($date) => Carbon::parse($date))
                ->sort()
                ->map(fn (Carbon $date) => $date->format('d M'))
                ->unique()
                ->implode(', '),
        ];
    }
}
