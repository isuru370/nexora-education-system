<?php

namespace App\Services\Web\Payment;

use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentClassEnrollment;
use App\Support\HallFee;
use Carbon\Carbon;

class PaymentDataBuilder
{
    /**
     * Build student information.
     */
    public function student(Student $student): array
    {
        $gradeName = null;

        if ($student->grade) {
            $gradeName = $student->grade->grade_name;
        }

        return [
            'id' => $student->id,
            'custom_id' => $student->custom_id,
            'full_name' => $student->full_name,
            'initial_name' => $student->initial_name,

            'image_url' => $student->img_url
                ? asset('storage/' . $student->img_url)
                : null,

            'mobile' => $student->mobile,
            'guardian_mobile' => $student->guardian_mobile,
            'guardian_name' => $student->guardian_name,
            'grade' => $gradeName,
        ];
    }

    /**
     * Build all active student classes.
     */
    public function classes($enrollments): array
    {
        return $enrollments
            ->map(function (StudentClassEnrollment $enrollment) {
                return $this->class($enrollment);
            })
            ->values()
            ->toArray();
    }

    /**
     * Build one class/enrollment.
     */
    public function class(
        StudentClassEnrollment $enrollment
    ): array {

        $studentClass = $enrollment->studentClass;
        $categoryFee = $enrollment->classCategoryFee;
        $category = null;
        $feeOption = $enrollment->classCategoryFeeOption;

        /*
        |--------------------------------------------------------------------------
        | Category
        |--------------------------------------------------------------------------
        */

        if ($categoryFee && $categoryFee->category) {
            $category = $categoryFee->category;
        }

        /*
        |--------------------------------------------------------------------------
        | Hall Fee
        |--------------------------------------------------------------------------
        */

        // highest hall price of the class's active schedule patterns
        $hallFee = HallFee::forEnrollment($enrollment);

        /*
        |--------------------------------------------------------------------------
        | Selected Fee Option
        |--------------------------------------------------------------------------
        */

        $classFee = 0;

        if ($enrollment->is_free_card) {
            $classFee = 0;
        } elseif ($feeOption) {
            $classFee = (float) $feeOption->fee;
        } else {
            /*
            |--------------------------------------------------------------------------
            | Fallback
            |--------------------------------------------------------------------------
            |
            | Keep compatibility with enrollment final_fee accessor.
            |
            */

            $classFee = (float) $enrollment->final_fee;
        }

        /*
        |--------------------------------------------------------------------------
        | Total Fee
        |--------------------------------------------------------------------------
        */

        $totalFee = round(
            $classFee + $hallFee,
            2
        );

        /*
        |--------------------------------------------------------------------------
        | Student Class Information
        |--------------------------------------------------------------------------
        */

        $className = null;
        $subjectName = null;
        $gradeName = null;
        $teacher = null;

        if ($studentClass) {
            $className = $studentClass->class_name;

            if ($studentClass->subject) {
                $subjectName = $studentClass->subject->subject_name;
            }

            if ($studentClass->grade) {
                $gradeName = $studentClass->grade->grade_name;
            }

            $teacher = $studentClass->teacher;
        }

        /*
        |--------------------------------------------------------------------------
        | Category Information
        |--------------------------------------------------------------------------
        */

        $categoryName = null;
        $categoryId = null;
        $feeId = null;

        if ($category) {
            $categoryName = $category->category_name;
            $categoryId = $category->id;
        }

        if ($categoryFee) {
            $feeId = $categoryFee->id;
        }

        /*
        |--------------------------------------------------------------------------
        | Fee Option Information
        |--------------------------------------------------------------------------
        */

        $payBefore = \App\Support\PromotedEnrollments::payableBefore($enrollment);

        $feeOptionData = null;

        if ($feeOption) {
            $feeOptionData = [
                'id' => $feeOption->id,
                'class_category_fee_id' =>
                    $feeOption->class_category_fee_id,
                'label' => $feeOption->label,
                'fee' => (float) $feeOption->fee,
                'is_default' => (bool) $feeOption->is_default,
                'is_active' => (bool) $feeOption->is_active,
                'note' => $feeOption->note,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Return
        |--------------------------------------------------------------------------
        */

        return [
            /*
            |--------------------------------------------------------------------------
            | Enrollment
            |--------------------------------------------------------------------------
            */

            'enrollment_id' => $enrollment->id,

            'branch_id' => (int) $enrollment->branch_id,

            // monthly | per_day (per class day: the fee is one day's)
            'payment_type' => \App\Support\PerDayFee::isPerDay($enrollment) ? 'per_day' : 'monthly',

            // a class + category, counted once for the multi-class discount
            'class_id' => (int) $enrollment->student_class_id,
            'class_category_fee_id' => (int) $enrollment->class_category_fee_id,

            'is_free_card' => (bool) $enrollment->is_free_card,

            /*
            |--------------------------------------------------------------------------
            | Class Information
            |--------------------------------------------------------------------------
            */

            'class_name' => $payBefore
                ? $className . ' (previous class: months before ' . $payBefore->format('M Y') . ')'
                : $className,

            // a promoted class's old place: only months before pay_before_month
            'previous_class' => $payBefore !== null,
            'pay_before_month' => $payBefore?->format('Y-m'),

            // its months still to pay (came to class, not paid): pay them or
            // skip them all; then the new class is shown
            'previous_due_months' => $payBefore
                ? array_map(fn ($m) => ['month' => $m, 'name' => \Illuminate\Support\Carbon::parse($m . '-01')->format('M Y')],
                    \App\Support\PromotedEnrollments::dueMonths($enrollment))
                : [],

            // the new class: the previous class's months were skipped (Undo)
            'previous_skip' => $payBefore ? null : (function () use ($enrollment) {
                $skip = \App\Support\PromotedEnrollments::skipForNewClass($enrollment);

                return $skip ? [
                    'id' => $skip->id,
                    'previous_enrollment_id' => (int) $skip->student_class_enrollment_id,
                    'class_name' => $skip->enrollment?->studentClass?->class_name,
                    'months' => array_map(fn ($m) => \Illuminate\Support\Carbon::parse($m . '-01')->format('M Y'), $skip->months ?? []),
                    'by' => $skip->user?->name,
                    'at' => $skip->created_at?->timezone('Asia/Colombo')->format('d M Y, h:i A'),
                ] : null;
            })(),

            'subject' => $subjectName,

            'grade' => $gradeName,

            'teacher_initials' => $this->teacherInitials(
                $teacher
            ),

            /*
            |--------------------------------------------------------------------------
            | Category
            |--------------------------------------------------------------------------
            */

            'category_name' => $categoryName,

            'category_id' => $categoryId,

            'fee_id' => $feeId,

            /*
            |--------------------------------------------------------------------------
            | Selected Fee Option
            |--------------------------------------------------------------------------
            */

            'fee_option' => $feeOptionData,

            /*
            |--------------------------------------------------------------------------
            | Fee
            |--------------------------------------------------------------------------
            */

            'class_fee' => $classFee,

            'hall_fee' => $hallFee,

            'total_fee' => $totalFee,

            /*
            |--------------------------------------------------------------------------
            | What to pay (class fee + hall fee)
            |--------------------------------------------------------------------------
            | The staff app sends final_fee as the payment amount, and the server
            | needs class fee + hall fee. (The web uses class_fee / total_fee.)
            */

            'final_fee' => $totalFee,

            /*
            |--------------------------------------------------------------------------
            | Balance
            |--------------------------------------------------------------------------
            */

            'balance' => (float) $enrollment->balance,

            /*
            |--------------------------------------------------------------------------
            | Payment Status
            |--------------------------------------------------------------------------
            */

            'payment_status' => $enrollment->payment_status,

            /*
            |--------------------------------------------------------------------------
            | Attendance
            |--------------------------------------------------------------------------
            */

            'attendance' => $this->attendance(
                $enrollment
            ),

            /*
            |--------------------------------------------------------------------------
            | Last Payment
            |--------------------------------------------------------------------------
            */

            'last_payment' => $this->lastPayment(
                $enrollment
            ),
        ];
    }

    /**
     * Build payment information.
     *
     * Used by:
     * - Single payment response
     * - Bulk payment response
     * - ReceiptService
     */
    public function payment(Payment $payment): array
    {
        $payment->loadMissing([
            'student.grade',

            'enrollment.studentClass.teacher',
            'enrollment.studentClass.subject',
            'enrollment.studentClass.grade',

            'enrollment.classCategoryFee.category',

            'enrollment.classCategoryFeeOption',

            /*
            |--------------------------------------------------------------------------
            | Historical fee snapshot
            |--------------------------------------------------------------------------
            */

            'splitSnapshot',
        ]);

        $student = $payment->student;
        $enrollment = $payment->enrollment;

        if (!$enrollment) {
            throw new \RuntimeException(
                'Payment enrollment not found.'
            );
        }

        $studentClass = $enrollment->studentClass;
        $categoryFee = $enrollment->classCategoryFee;
        $feeOption = $enrollment->classCategoryFeeOption;

        $category = null;

        if ($categoryFee && $categoryFee->category) {
            $category = $categoryFee->category;
        }

        /*
        |--------------------------------------------------------------------------
        | Fee Snapshot
        |--------------------------------------------------------------------------
        |
        | For completed payments, use historical snapshot.
        |
        */

        $snapshot = $payment->splitSnapshot;

        /*
        |--------------------------------------------------------------------------
        | Class Fee
        |--------------------------------------------------------------------------
        */

        if ($snapshot) {
            $classFee = (float) $snapshot->class_fee;
        } elseif ($enrollment->is_free_card) {
            $classFee = 0;
        } elseif ($feeOption) {
            $classFee = (float) $feeOption->fee;
        } else {
            $classFee = (float) $enrollment->final_fee;
        }

        /*
        |--------------------------------------------------------------------------
        | Hall Fee
        |--------------------------------------------------------------------------
        */

        if ($snapshot) {
            $hallFee = (float) $snapshot->hall_fee;
        } else {
            $hallFee = $this->getCurrentHallFee(
                $enrollment
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Total Fee
        |--------------------------------------------------------------------------
        */

        if ($snapshot) {
            $totalFee = (float) $snapshot->total_fee;
        } else {
            $totalFee = round(
                $classFee + $hallFee,
                2
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Paid Amount
        |--------------------------------------------------------------------------
        */

        $paidAmount = (float) $payment->amount;

        /*
        |--------------------------------------------------------------------------
        | Balance
        |--------------------------------------------------------------------------
        */

        $balance = max(
            $totalFee - $paidAmount,
            0
        );

        /*
        |--------------------------------------------------------------------------
        | Student Information
        |--------------------------------------------------------------------------
        */

        $studentData = null;

        if ($student) {
            $studentGrade = null;

            if ($student->grade) {
                $studentGrade = $student->grade->grade_name;
            }

            $studentData = [
                'id' => $student->id,
                'custom_id' => $student->custom_id,

                'name' => $student->initial_name
                    ?: $student->full_name,

                'full_name' => $student->full_name,
                'initial_name' => $student->initial_name,

                'mobile' => $student->mobile,
                'guardian_mobile' => $student->guardian_mobile,
                'guardian_name' => $student->guardian_name,

                'grade' => $studentGrade,

                'image_url' => $student->img_url
                    ? asset(
                        'storage/' . $student->img_url
                    )
                    : null,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Class Information
        |--------------------------------------------------------------------------
        */

        $classData = [
            'enrollment_id' => $enrollment->id,
            'class_name' => null,
            'subject' => null,
            'grade' => null,
            'teacher_initials' => null,
        ];

        if ($studentClass) {
            $classGrade = null;
            $subject = null;

            if ($studentClass->grade) {
                $classGrade = $studentClass
                    ->grade
                    ->grade_name;
            }

            if ($studentClass->subject) {
                $subject = $studentClass
                    ->subject
                    ->subject_name;
            }

            $classData = [
                'enrollment_id' => $enrollment->id,

                'class_name' => $studentClass->class_name,

                'subject' => $subject,

                'grade' => $classGrade,

                'teacher_initials' => $this->teacherInitials(
                    $studentClass->teacher
                ),
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Category Information
        |--------------------------------------------------------------------------
        */

        $categoryData = [
            'id' => null,
            'name' => null,
            'fee_id' => null,
        ];

        if ($category) {
            $categoryData['id'] = $category->id;
            $categoryData['name'] = $category->category_name;
        }

        if ($categoryFee) {
            $categoryData['fee_id'] = $categoryFee->id;
        }

        /*
        |--------------------------------------------------------------------------
        | Fee Option Information
        |--------------------------------------------------------------------------
        */

        $feeOptionData = null;

        if ($feeOption) {
            $feeOptionData = [
                'id' => $feeOption->id,

                'class_category_fee_id' =>
                    $feeOption->class_category_fee_id,

                'label' => $feeOption->label,

                'fee' => (float) $feeOption->fee,

                'is_default' =>
                    (bool) $feeOption->is_default,

                'is_active' =>
                    (bool) $feeOption->is_active,

                'note' => $feeOption->note,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Payment Month
        |--------------------------------------------------------------------------
        */

        $paymentMonth = null;

        if ($payment->payment_month) {
            $paymentMonth = Carbon::parse(
                $payment->payment_month
            )->format('Y-m-d');
        }

        /*
        |--------------------------------------------------------------------------
        | Payment Status
        |--------------------------------------------------------------------------
        */

        $paymentStatus = $paidAmount >= $totalFee
            ? 'paid'
            : 'unpaid';

        /*
        |--------------------------------------------------------------------------
        | Return
        |--------------------------------------------------------------------------
        */

        return [
            /*
            |--------------------------------------------------------------------------
            | Payment
            |--------------------------------------------------------------------------
            */

            'payment_id' => $payment->id,

            'receipt_number' => $payment->receipt_number,
            // printed on the staff app when it was taken offline (OF-...)
            'offline_receipt_number' => $payment->offline_receipt_number,

            'payment_month' => $paymentMonth,

            'payment_method' => $payment->payment_method,

            'mark_method' => $payment->mark_method,

            'paid_at' => $payment->paid_at
                ? $payment->paid_at->format(
                    'Y-m-d H:i:s'
                )
                : null,

            /*
            |--------------------------------------------------------------------------
            | Student
            |--------------------------------------------------------------------------
            */

            'student' => $studentData,

            /*
            |--------------------------------------------------------------------------
            | Class
            |--------------------------------------------------------------------------
            */

            'class' => $classData,

            /*
            |--------------------------------------------------------------------------
            | Category
            |--------------------------------------------------------------------------
            */

            'category' => $categoryData,

            /*
            |--------------------------------------------------------------------------
            | Selected Fee Option
            |--------------------------------------------------------------------------
            */

            'fee_option' => $feeOptionData,

            /*
            |--------------------------------------------------------------------------
            | Fee
            |--------------------------------------------------------------------------
            */

            'fee' => [
                'class_fee' => $classFee,

                'hall_fee' => $hallFee,

                'total_fee' => $totalFee,

                'final_fee' => $classFee,

                'discount_amount' =>
                    (float) $payment->discount_amount,

                // part of the discount: several classes paid at once
                'multi_class_discount' =>
                    (float) ($payment->multi_class_discount ?? 0),

                // per class day: the day paid (e.g. "Fri, 5 Dec")
                'class_day' => $payment->class_schedule_id && $payment->classSchedule
                    ? \Illuminate\Support\Carbon::parse($payment->classSchedule->class_date)->format('D, j M')
                    : null,

                'paid_amount' => $paidAmount,

                'balance' => $balance,

                'payment_status' => $paymentStatus,
            ],
        ];
    }

    /**
     * Get current hall fee.
     *
     * Used when payment does not have snapshot data.
     */
    private function getCurrentHallFee(
        StudentClassEnrollment $enrollment
    ): float {
        return HallFee::forEnrollment($enrollment);
    }

    /**
     * Get teacher initials.
     */
    private function teacherInitials($teacher): ?string
    {
        if (!$teacher) {
            return null;
        }

        if (!empty($teacher->initials)) {
            return $teacher->initials;
        }

        if (!empty($teacher->initial_name)) {
            return $teacher->initial_name;
        }

        return null;
    }

    /**
     * Attendance.
     */
    private function attendance(
        StudentClassEnrollment $enrollment
    ): array {
        return [
            'class_days' => 0,
            'attended_days' => 0,
        ];
    }

    /**
     * Get latest completed payment for this enrollment.
     */
    private function lastPayment(
        StudentClassEnrollment $enrollment
    ): ?array {

        $payment = $enrollment
            ->payments()
            ->where('status', 'completed')
            ->orderByDesc('payment_month')
            ->orderByDesc('paid_at')
            ->first();

        if (!$payment) {
            // promoted to this class: the old class's last payment
            $previous = \App\Support\PromotedEnrollments::previousLastPayment($enrollment);
            if (!$previous) {
                return null;
            }
            $month = $previous->payment_month ? \Illuminate\Support\Carbon::parse($previous->payment_month) : null;

            return [
                'id' => $previous->id,
                'receipt_number' => $previous->receipt_number,
                'offline_receipt_number' => $previous->offline_receipt_number ?? null,
                'amount' => (float) $previous->amount,
                'payment_month' => $month?->format('Y-m-d'),
                'payment_month_name' => $month ? $month->format('F Y') . ' (previous class: ' . $previous->class_name . ')' : null,
                'paid_at' => $previous->paid_at ? \Illuminate\Support\Carbon::parse($previous->paid_at)->format('Y-m-d H:i:s') : null,
                'payment_method' => $previous->payment_method,
                'previous_class' => $previous->class_name,
            ];
        }

        return [
            'id' => $payment->id,

            'receipt_number' => $payment->receipt_number,
            // printed on the staff app when it was taken offline (OF-...)
            'offline_receipt_number' => $payment->offline_receipt_number,

            'amount' => (float) $payment->amount,

            'payment_month' => $payment->payment_month
                ? $payment->payment_month->format('Y-m-d')
                : null,

            'payment_month_name' => $payment->payment_month
                ? $payment->payment_month->format('F Y')
                : null,

            'paid_at' => $payment->paid_at
                ? $payment->paid_at->format(
                    'Y-m-d H:i:s'
                )
                : null,

            'payment_method' => $payment->payment_method,
        ];
    }
}