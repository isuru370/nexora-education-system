<?php

namespace App\Services\Web\Payment;

use App\Models\Student;
use App\Models\StudentClassEnrollment;
use App\Support\PromotedEnrollments;
use Illuminate\Database\Eloquent\Collection;

class PaymentStudentFinder
{
    /**
     * Find active student using:
     * - Student Custom ID
     * - Temporary QR Code
     */
    public function findStudent(string $code): ?Student
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        return Student::query()
            ->where('is_active', true)
            ->where(function ($query) use ($code) {
                $query->where('custom_id', $code)
                    ->orWhere('temporary_qr_code', $code);
            })
            ->with([
                'grade',
            ])
            ->first();
    }

    /**
     * Get all active class enrollments.
     */
    public function getActiveEnrollments(
        Student $student
    ): Collection {
        return StudentClassEnrollment::query()
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->with([
                /*
                |--------------------------------------------------------------------------
                | Class Information
                |--------------------------------------------------------------------------
                */

                'studentClass.teacher',
                'studentClass.subject',
                'studentClass.grade',

                /*
                |--------------------------------------------------------------------------
                | Hall Information
                |--------------------------------------------------------------------------
                */

                'studentClass.schedulePatterns' => function ($query) {
                    $query
                        ->where('is_active', true)
                        ->with('hall');
                },

                /*
                |--------------------------------------------------------------------------
                | Category
                |--------------------------------------------------------------------------
                */

                'classCategoryFee.category',

                /*
                |--------------------------------------------------------------------------
                | Selected Fee Option
                |--------------------------------------------------------------------------
                |
                | IMPORTANT:
                | Enrollment fee is now taken from the selected fee option.
                |
                */

                'classCategoryFeeOption',
            ])
            ->get()
            // a promoted class's old place: months before the promotion can still be paid
            ->concat(PromotedEnrollments::forStudent($student->id, $this->enrollmentRelations()))
            // one row per promoted class: the previous one while it has months to pay
            ->pipe(fn ($enrollments) => PromotedEnrollments::onePerClass($enrollments))
            ->values();
    }

    private function enrollmentRelations(): array
    {
        return [
            'studentClass.teacher',
            'studentClass.subject',
            'studentClass.grade',
            'studentClass.schedulePatterns' => function ($query) {
                $query->where('is_active', true)->with('hall');
            },
            'classCategoryFee.category',
            'classCategoryFeeOption',
        ];
    }

    /**
     * Find one active enrollment belonging to the student.
     */
    public function findEnrollment(
        Student $student,
        int $enrollmentId
    ): ?StudentClassEnrollment {
        $enrollment = StudentClassEnrollment::query()
            ->where('id', $enrollmentId)
            ->where('student_id', $student->id)
            ->with([
                'branch',  
                'studentClass.teacher',
                'studentClass.subject',
                'studentClass.grade',
                'studentClass.schedulePatterns' => function ($query) {
                    $query->where('is_active', true)->with('hall');
                },
                'classCategoryFee.category',
                'classCategoryFeeOption',
            ])
            ->first();

        if (!$enrollment) {
            return null;
        }

        // inactive: only the old place of a promoted class (its earlier months)
        if (!$enrollment->is_active && PromotedEnrollments::payableBefore($enrollment) === null) {
            return null;
        }

        return $enrollment;
    }
}
