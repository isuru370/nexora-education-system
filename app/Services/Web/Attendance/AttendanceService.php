<?php

namespace App\Services\Web\Attendance;

use App\Models\ClassSchedule;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentClassEnrollment;
use App\Services\Notification\AttendanceNotificationService;
use Carbon\Carbon;
use Throwable;

class AttendanceService
{
    protected $studentFinder;

    protected $scheduleFinder;

    protected $attendanceMarker;

    /**
     * AttendanceService constructor.
     */
    public function __construct(
        AttendanceStudentFinder $studentFinder,
        AttendanceScheduleFinder $scheduleFinder,
        AttendanceMarker $attendanceMarker,
        protected AttendanceNotificationService $attendanceNotification
    ) {
        $this->studentFinder = $studentFinder;
        $this->scheduleFinder = $scheduleFinder;
        $this->attendanceMarker = $attendanceMarker;
    }

    /**
     * Main attendance flow.
     *
     * Student ID / QR
     *      ↓
     * Find Student
     *      ↓
     * Find Active Enrollment
     *      ↓
     * Find Current Class
     *      ↓
     * Check Branch Access
     *      ↓
     * Check Duplicate
     *      ↓
     * Mark Attendance
     *      ↓
     * Monthly Summary
     *      ↓
     * Final Response
     */
    /**
     * @param  int|null  $scheduleId  The class the user picked, when the
     *                                student had more than one class open.
     */
    public function scan(
        string $code,
        string $markMethod,
        ?int $scheduleId = null
    ): array {
        try {

            /*
            |--------------------------------------------------------------------------
            | 1. Find Student
            |--------------------------------------------------------------------------
            */

            $student = $this->studentFinder->findStudent($code);

            if (!$student) {
                return $this->error(
                    'Student not found.',
                    404
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 2. Find Active Enrollments
            |--------------------------------------------------------------------------
            */

            $enrollments = $this->studentFinder
                ->getActiveEnrollments($student);

            if ($enrollments->isEmpty()) {
                return $this->error(
                    'Student has no active class enrollment.',
                    422,
                    [
                        'student' => $this->studentData($student),
                    ]
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 3. Find Current Schedule
            |--------------------------------------------------------------------------
            */

            $open = $this->scheduleFinder
                ->findScannableSchedules($enrollments);

            if ($open->isEmpty()) {
                return $this->error(
                    'No active class found for this student at this time.',
                    422,
                    [
                        'student' => $this->studentData($student),
                    ]
                );
            }

            /*
            | 3a. More than one class open (e.g. A 4:30-6:00 and B 6:00-8:00
            |     at 5:30): never guess. The user picks the class and scans
            |     again with its schedule_id.
            */

            if ($scheduleId !== null) {
                $current = $open->first(
                    fn ($item) => (int) $item['schedule']->id === $scheduleId
                );

                if (!$current) {
                    return $this->error(
                        'The selected class is not open for attendance now.',
                        422,
                        [
                            'student' => $this->studentData($student),
                        ]
                    );
                }
            } elseif ($open->count() > 1) {
                return $this->chooseClass($student, $open);
            } else {
                $current = $open->first();
            }

            $schedule = $current['schedule'];

            $enrollment = $current['enrollment'];

            /*
            |--------------------------------------------------------------------------
            | 4. Mark Attendance
            |--------------------------------------------------------------------------
            */

            $markResult = $this->attendanceMarker->mark(
                $student,
                $enrollment,
                $schedule,
                $markMethod
            );

            /*
            |--------------------------------------------------------------------------
            | 4a. Marking Failed
            |--------------------------------------------------------------------------
            |
            | Example: schedule not found, no branch access,
            | invalid mark method.
            |
            */

            if (
                empty($markResult['marked']) &&
                empty($markResult['already_marked'])
            ) {
                return $this->error(
                    $markResult['message'] ?? 'Unable to mark attendance.',
                    $markResult['status_code'] ?? 422,
                    [
                        'student' => $this->studentData($student),
                        'schedule' => $this->scheduleData($schedule),
                    ]
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 5. Monthly Summary
            |--------------------------------------------------------------------------
            */

            $monthlySummary = $this->getMonthlySummary(
                $student,
                $enrollment
            );

            /*
            |--------------------------------------------------------------------------
            | 6. Build Final Response
            |--------------------------------------------------------------------------
            */

            $data = $this->buildResponse(
                $student,
                $enrollment,
                $schedule,
                $markResult['attendance'],
                $markResult['already_marked'],
                $monthlySummary
            );

            /*
            |--------------------------------------------------------------------------
            | 7. Already Marked
            |--------------------------------------------------------------------------
            */

            if ($markResult['already_marked']) {
                return [
                    'success' => true,
                    'message' => 'Attendance already marked for this class.',
                    'data' => $data,
                    'status_code' => 200,
                ];
            }

            /*
            |--------------------------------------------------------------------------
            | 8. Successfully Marked
            |--------------------------------------------------------------------------
            */

            /*
            |--------------------------------------------------------------------------
            | 9. Tell the parent (SMS or parent-app push, as chosen in
            |    Settings > Notifications). Used by the web page and the
            |    staff app scan; a notification error never fails attendance.
            |--------------------------------------------------------------------------
            */

            $this->attendanceNotification->sendSuccess(
                $student,
                $markResult['attendance'],
                $enrollment
            );

            return [
                'success' => true,
                'message' => 'Attendance marked successfully.',
                'data' => $data,
                'status_code' => 201,
            ];
        } catch (Throwable $e) {

            report($e);

            return [
                'success' => false,
                'message' => 'Something went wrong while processing attendance.',
                'data' => null,
                'status_code' => 500,
            ];
        }
    }

    /**
     * Monthly attendance + payment summary.
     */
    protected function getMonthlySummary(
        Student $student,
        StudentClassEnrollment $enrollment
    ): array {
        $monthStart = Carbon::now()->startOfMonth();

        $monthEnd = Carbon::now()->endOfMonth();

        /*
        |--------------------------------------------------------------------------
        | 1. Class Days
        |--------------------------------------------------------------------------
        |
        | Only completed schedules are counted.
        |
        */

        $classDays = ClassSchedule::query()
            ->where(
                'student_class_id',
                $enrollment->student_class_id
            )
            ->where(
                'class_category_fee_id',
                $enrollment->class_category_fee_id
            )
            ->whereBetween('class_date', [
                $monthStart->toDateString(),
                $monthEnd->toDateString(),
            ])
            ->where('status', 'completed')
            ->where('is_active', true)
            ->count();

        /*
        |--------------------------------------------------------------------------
        | 2. Attended Days
        |--------------------------------------------------------------------------
        */

        $attendedDays = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->where(
                'student_class_enrollment_id',
                $enrollment->id
            )
            ->whereHas('classSchedule', function ($query) use (
                $enrollment,
                $monthStart,
                $monthEnd
            ) {
                $query
                    ->where(
                        'student_class_id',
                        $enrollment->student_class_id
                    )
                    ->where(
                        'class_category_fee_id',
                        $enrollment->class_category_fee_id
                    )
                    ->whereBetween('class_date', [
                        $monthStart->toDateString(),
                        $monthEnd->toDateString(),
                    ])
                    ->where('status', 'completed')
                    ->where('is_active', true);
            })
            ->count();

        /*
        |--------------------------------------------------------------------------
        | 3. Absent Days
        |--------------------------------------------------------------------------
        */

        $absentDays = max(
            $classDays - $attendedDays,
            0
        );

        /*
        |--------------------------------------------------------------------------
        | 4. Attendance Percentage
        |--------------------------------------------------------------------------
        */

        $attendancePercentage = $classDays > 0
            ? round(
                ($attendedDays / $classDays) * 100,
                2
            )
            : 0;

        /*
        |--------------------------------------------------------------------------
        | 5. Last Payment
        |--------------------------------------------------------------------------
        */

        // Only real (completed) payments - cancelled / refunded ones are ignored
        $lastPayment = Payment::query()
            ->where('student_id', $student->id)
            ->where(
                'student_class_enrollment_id',
                $enrollment->id
            )
            ->where('status', 'completed')
            ->latest('paid_at')
            ->latest('id')
            ->first();

        // promoted to this class and nothing paid here yet: the old class's
        // last payment (shown with the old class's name)
        $previousClass = null;
        if (!$lastPayment && ($previous = \App\Support\PromotedEnrollments::previousLastPayment($enrollment))) {
            $lastPayment = Payment::query()->find($previous->id);
            $previousClass = $lastPayment ? $previous->class_name : null;
        }

        /*
        |--------------------------------------------------------------------------
        | 5b. Paid For The Current Month
        |--------------------------------------------------------------------------
        */

        $currentMonthPaid = (float) Payment::query()
            ->where('student_id', $student->id)
            ->where(
                'student_class_enrollment_id',
                $enrollment->id
            )
            ->where('status', 'completed')
            ->whereBetween('payment_month', [
                Carbon::now()->startOfMonth()->toDateString(),
                Carbon::now()->endOfMonth()->toDateString(),
            ])
            ->sum('amount');

        /*
        |--------------------------------------------------------------------------
        | 6. Return Summary
        |--------------------------------------------------------------------------
        */

        return [
            'month' => Carbon::now()->format('Y-m'),

            'class_days' => $classDays,

            'attended_days' => $attendedDays,

            'absent_days' => $absentDays,

            'attendance_percentage' => $attendancePercentage,

            'current_month_paid' => $currentMonthPaid,

            'last_payment' => $lastPayment
                ? [
                    'payment_id' => $lastPayment->id,

                    'amount' => (float) $lastPayment->amount,

                    'discount_amount' => (float) (
                        $lastPayment->discount_amount ?? 0
                    ),

                    'paid_at' => optional(
                        $lastPayment->paid_at
                    )->format('Y-m-d H:i:s'),

                    'payment_month' => optional(
                        $lastPayment->payment_month
                    )->format('Y-m'),

                    'payment_method' =>
                    $lastPayment->payment_method,

                    'receipt_number' =>
                    $lastPayment->receipt_number,

                    'status' =>
                    $lastPayment->status,

                    // paid to the class the student was promoted from
                    'previous_class' => $previousClass,
                ]
                : null,
        ];
    }

    /**
     * Payment state of the current month for one enrollment.
     */
    protected function currentMonthPayment(
        bool $isFreeCard,
        float $finalFee,
        float $paidAmount,
        string $month
    ): array {
        if ($isFreeCard) {
            $status = 'free';
        } elseif ($paidAmount <= 0) {
            $status = 'unpaid';
        } elseif ($paidAmount + 0.009 >= $finalFee) {
            $status = 'paid';
        } else {
            $status = 'partial';
        }

        return [
            'month' => $month,
            'month_name' => Carbon::parse($month . '-01')->format('F Y'),
            'status' => $status,
            'is_paid' => in_array($status, ['free', 'paid'], true),
            'fee' => $finalFee,
            'paid_amount' => round($paidAmount, 2),
            'balance' => round(max($finalFee - $paidAmount, 0), 2),
        ];
    }

    /**
     * Build final API response.
     */
    protected function buildResponse(
        Student $student,
        StudentClassEnrollment $enrollment,
        ClassSchedule $schedule,
        ?StudentAttendance $attendance,
        bool $alreadyMarked,
        array $monthlySummary
    ): array {
        /*
        |--------------------------------------------------------------------------
        | Selected Fee Option
        |--------------------------------------------------------------------------
        */

        $feeOption = $enrollment->classCategoryFeeOption;

        /*
        |--------------------------------------------------------------------------
        | Final Fee
        |--------------------------------------------------------------------------
        */

        $finalFee = $enrollment->is_free_card
            ? 0
            : (float) optional($feeOption)->fee;

        /*
        |--------------------------------------------------------------------------
        | Payment
        |--------------------------------------------------------------------------
        */

        $lastPayment = $monthlySummary['last_payment'];

        /*
        |--------------------------------------------------------------------------
        | Attendance Summary
        |--------------------------------------------------------------------------
        */

        $attendanceSummary = [
            'month' => $monthlySummary['month'],

            'total_count' => $monthlySummary['class_days'],

            'present_count' => $monthlySummary['attended_days'],

            'absent_count' => $monthlySummary['absent_days'],

            'attendance_percentage' =>
            (int) round(
                $monthlySummary['attendance_percentage']
            ),
        ];

        /*
        |--------------------------------------------------------------------------
        | Tute
        |--------------------------------------------------------------------------
        |
        | Tute issue system is not connected to this new attendance
        | service yet.
        |
        */

        $tute = [
            'month' => $monthlySummary['month'],
            'is_issued' => false,
            'issued_at' => null,
            'note' => null,
        ];

        /*
        |--------------------------------------------------------------------------
        | Final Response
        |--------------------------------------------------------------------------
        */

        return [
            /*
            |--------------------------------------------------------------------------
            | Student
            |--------------------------------------------------------------------------
            */

            'student' => $this->studentData($student),

            /*
            |--------------------------------------------------------------------------
            | Schedule
            |--------------------------------------------------------------------------
            */

            'schedule' => $this->scheduleData($schedule),

            /*
            |--------------------------------------------------------------------------
            | Enrollment
            |--------------------------------------------------------------------------
            */

            'enrollment' => [
                'id' => $enrollment->id,

                'student_class_id' =>
                $enrollment->student_class_id,

                'class_category_fee_id' =>
                $enrollment->class_category_fee_id,

                'class_category_fee_option_id' =>
                $enrollment->class_category_fee_option_id,

                'final_fee' => $finalFee,

                'is_free_card' =>
                (bool) $enrollment->is_free_card,

                'class_category_fee_option' =>
                $feeOption
                    ? [
                        'id' => $feeOption->id,

                        'class_category_fee_id' =>
                        $feeOption->class_category_fee_id,

                        'label' =>
                        $feeOption->label,

                        'fee' =>
                        (float) $feeOption->fee,

                        'is_default' =>
                        (bool) $feeOption->is_default,

                        'is_active' =>
                        (bool) $feeOption->is_active,
                    ]
                    : null,
            ],

            /*
            |--------------------------------------------------------------------------
            | Last Payment
            |--------------------------------------------------------------------------
            */

            'last_payment' => $lastPayment,

            /*
            |--------------------------------------------------------------------------
            | This Month's Payment
            |--------------------------------------------------------------------------
            |
            | status: free | paid | partial | unpaid
            |
            */

            'current_month_payment' => $this->currentMonthPayment(
                (bool) $enrollment->is_free_card,
                $finalFee,
                (float) ($monthlySummary['current_month_paid'] ?? 0),
                $monthlySummary['month']
            ),

            /*
            |--------------------------------------------------------------------------
            | Attendance
            |--------------------------------------------------------------------------
            */

            'attendance' => [
                'id' => $attendance
                    ? $attendance->id
                    : null,

                'status' => 'present',

                'marked_at' => $attendance
                    ? optional(
                        $attendance->attended_at
                    )->format('Y-m-d H:i:s')
                    : null,

                'mark_method' => $attendance
                    ? $attendance->mark_method
                    : null,

                'already_marked' => $alreadyMarked,
            ],

            /*
            |--------------------------------------------------------------------------
            | Monthly Attendance Summary
            |--------------------------------------------------------------------------
            */

            'attendance_summary' => $attendanceSummary,

            /*
            |--------------------------------------------------------------------------
            | Tute
            |--------------------------------------------------------------------------
            */

            'tute' => $tute,
        ];
    }

    /**
     * Build schedule response.
     */
    /**
     * 409: the student has several classes open now - list them so the
     * user can pick one. Nothing is marked.
     */
    protected function chooseClass(Student $student, $open): array
    {
        $marked = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->whereIn('class_schedule_id', $open->pluck('schedule.id'))
            ->pluck('class_schedule_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $now = Carbon::now();

        $classes = $open->map(function ($item) use ($marked, $now) {
            $schedule = $item['schedule'];
            $start = Carbon::parse($now->toDateString() . ' ' . $schedule->start_time);

            return $this->scheduleData($schedule) + [
                'schedule_id' => (int) $schedule->id,
                'enrollment_id' => (int) $item['enrollment']->id,
                'is_started' => $now->gte($start),
                'already_marked' => in_array((int) $schedule->id, $marked, true),
            ];
        })->values()->all();

        return [
            'success' => false,
            'message' => 'This student has ' . count($classes) . ' classes now. Choose the class to mark attendance.',
            'data' => [
                'requires_class_selection' => true,
                'student' => $this->studentData($student),
                'classes' => $classes,
            ],
            'status_code' => 409,
        ];
    }

    protected function scheduleData(
        ClassSchedule $schedule
    ): array {
        $studentClass = $schedule->studentClass;

        $classCategoryFee = $schedule->classCategoryFee;

        $category = $classCategoryFee
            ? $classCategoryFee->category
            : null;

        return [
            'id' => $schedule->id,

            'branch' => $this->branchData($schedule),

            'class_date' => optional(
                $schedule->class_date
            )->format('Y-m-d'),

            'start_time' => $schedule->start_time,

            'end_time' => $schedule->end_time,

            'hall' => $this->hallName($schedule),

            'class' => [
                'id' => $studentClass
                    ? $studentClass->id
                    : null,

                'class_name' => $studentClass
                    ? $studentClass->class_name
                    : '',

                'teacher' => $this->teacherName(
                    $studentClass
                ),

                'subject' => $this->subjectName(
                    $studentClass
                ),

                'grade' => $this->gradeName(
                    $studentClass
                ),

                'category' => $category
                    ? $category->category_name
                    : '',
            ],
        ];
    }

    /**
     * Get branch of the class.
     */
    protected function branchData(
        ClassSchedule $schedule
    ): array {
        if (!$schedule->relationLoaded('branch')) {
            $schedule->load('branch:id,name,code');
        }

        $branch = $schedule->branch;

        return [
            'id' => $schedule->branch_id
                ? (int) $schedule->branch_id
                : null,

            'name' => optional($branch)->name ?? '',

            'code' => optional($branch)->code ?? '',
        ];
    }

    /**
     * Get hall name.
     */
    protected function hallName(
        ClassSchedule $schedule
    ): string {
        if (!$schedule->relationLoaded('hall')) {
            $schedule->load('hall');
        }

        return optional($schedule->hall)->hall_name ?? '';
    }

    /**
     * Get teacher name.
     */
    protected function teacherName($studentClass): string
    {
        if (!$studentClass) {
            return '';
        }

        if (!$studentClass->relationLoaded('teacher')) {
            $studentClass->load('teacher');
        }

        $teacher = $studentClass->teacher;

        if (!$teacher) {
            return '';
        }

        // teachers table: full_name / initials
        return $teacher->full_name
            ?: ($teacher->initials ?: '');
    }

    /**
     * Get subject name.
     */
    protected function subjectName($studentClass): string
    {
        if (!$studentClass) {
            return '';
        }

        if (!$studentClass->relationLoaded('subject')) {
            $studentClass->load('subject');
        }

        return optional(
            $studentClass->subject
        )->subject_name ?? '';
    }

    /**
     * Get grade name.
     */
    protected function gradeName($studentClass): string
    {
        if (!$studentClass) {
            return '';
        }

        if (!$studentClass->relationLoaded('grade')) {
            $studentClass->load('grade');
        }

        return optional(
            $studentClass->grade
        )->grade_name ?? '';
    }

    /**
     * Student data for response.
     */
    protected function studentData(
        Student $student
    ): array {
        return [
            'id' => $student->id,

            'student_code' =>
            $student->custom_id,

            'custom_id' =>
            $student->custom_id,

            'full_name' =>
            $student->full_name,

            'initial_name' =>
            $student->initial_name,

            'guardian_mobile' =>
            $student->guardian_mobile,

            'img_url' => $student->img_url
                ? asset(
                    'storage/' . $student->img_url
                )
                : '',

            'grade' => $student->grade
                ? [
                    'id' => $student->grade->id,
                    'grade_name' =>
                    $student->grade->grade_name,
                ]
                : [
                    'id' => 0,
                    'grade_name' => '',
                ],
        ];
    }

    /**
     * Standard error response.
     */
    protected function error(
        string $message,
        int $statusCode,
        ?array $data = null
    ): array {
        return [
            'success' => false,

            'message' => $message,

            'data' => $data,

            'status_code' => $statusCode,
        ];
    }
}