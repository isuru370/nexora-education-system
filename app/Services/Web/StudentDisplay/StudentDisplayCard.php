<?php

namespace App\Services\Web\StudentDisplay;

use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentClassEnrollment;
use App\Support\StudentDisplay;
use Illuminate\Support\Carbon;

/**
 * What the Student Display shows for one student. Only the student's own
 * things: no phone numbers, address, guardian or discount details.
 */
class StudentDisplayCard
{
    /** Due months are looked for in this month and the months before (6 in all) */
    public const DUE_MONTHS = 6;

    public function build(array $entry): ?array
    {
        $student = Student::query()->with('grade')->find((int) $entry['student_id']);
        if (!$student) {
            return null;
        }

        $month = now()->startOfMonth();
        $today = now()->toDateString();

        $enrollments = StudentClassEnrollment::query()
            ->with(['studentClass:id,class_name', 'classCategoryFee.category'])
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->get();

        // months paid, per class (any enrollment row of the class), in the
        // months the display looks at (this month and the 5 before)
        $from = $month->copy()->subMonths(self::DUE_MONTHS - 1);
        $paidMonths = Payment::query()
            ->join('student_class_enrollments as e', 'e.id', '=', 'payments.student_class_enrollment_id')
            ->where('payments.student_id', $student->id)
            ->where('payments.status', 'completed')
            ->whereDate('payments.payment_month', '>=', $from->toDateString())
            ->get(['e.student_class_id', 'payments.payment_month'])
            ->groupBy(fn ($row) => (int) $row->student_class_id)
            ->map(fn ($rows) => $rows->map(fn ($row) => Carbon::parse($row->payment_month)->format('Y-m'))->unique()->values());

        // marked today: class => time
        $attendedToday = StudentAttendance::query()
            ->join('student_class_enrollments as e', 'e.id', '=', 'student_attendances.student_class_enrollment_id')
            ->where('student_attendances.student_id', $student->id)
            ->whereDate('student_attendances.attended_at', $today)
            ->get(['e.student_class_id', 'student_attendances.attended_at'])
            ->mapWithKeys(fn ($row) => [(int) $row->student_class_id => Carbon::parse($row->attended_at)->format('h:i A')]);

        $classes = $enrollments->map(function (StudentClassEnrollment $e) use ($paidMonths, $attendedToday, $from, $month) {
            $classId = (int) $e->student_class_id;
            $paid = $paidMonths->get($classId, collect());

            // not paid months: from the enrolled month (at most 6 months back)
            // to this month. A free card is not shown as paid or due.
            $due = [];
            if (!$e->is_free_card) {
                $start = $e->enrolled_at ? Carbon::parse($e->enrolled_at)->startOfMonth()->max($from) : $from->copy();
                for ($m = $start->copy(); $m->lte($month); $m->addMonth()) {
                    if (!$paid->contains($m->format('Y-m'))) {
                        $due[] = $m->format('M Y');
                    }
                }
            }

            return [
                'name' => $e->studentClass?->class_name ?? 'Class',
                'category' => $e->classCategoryFee?->category?->category_name,
                'fee' => $e->is_free_card ? null : ($paid->contains($month->format('Y-m')) ? 'paid' : 'due'),
                'due_months' => $due,
                'attended_at' => $attendedToday[$classId] ?? null,
            ];
        })->sortBy('name')->values()->all();

        // just paid (this visit): payments of the last 10 minutes
        $paidNow = [];
        if ($entry['event'] === StudentDisplay::PAYMENT) {
            $paidNow = Payment::query()
                ->with('enrollment.studentClass:id,class_name')
                ->where('student_id', $student->id)
                ->where('status', 'completed')
                ->where('created_at', '>=', now()->subMinutes(10))
                ->orderBy('payment_month')
                ->get()
                ->map(fn (Payment $p) => [
                    'class' => $p->enrollment?->studentClass?->class_name ?? 'Class',
                    'month' => Carbon::parse($p->payment_month)->format('F Y'),
                    'amount' => number_format((float) $p->amount, 2),
                ])
                ->all();
        }

        return [
            'event' => $entry['event'],
            'headline' => $this->headline($entry),
            'at' => Carbon::parse($entry['at'])->format('h:i A'),
            'month' => $month->format('F Y'),
            'student' => [
                'name' => $student->initial_name ?: $student->full_name,
                'code' => $student->custom_id ?: $student->temporary_qr_code,
                'grade' => $this->gradeLabel($student->grade?->grade_name),
                'photo' => $student->img_url ? asset('storage/' . $student->img_url) : null,
            ],
            'classes' => $classes,
            'due' => collect($classes)->filter(fn ($c) => $c['due_months'])->map(fn ($c) => [
                'class' => $c['name'],
                'months' => $c['due_months'],
            ])->values()->all(),
            'paid_now' => $paidNow,
            'paid_now_total' => number_format(collect($paidNow)->sum(fn ($p) => (float) str_replace(',', '', $p['amount'])), 2),
        ];
    }

    private function headline(array $entry): string
    {
        $already = str_contains(strtolower((string) ($entry['message'] ?? '')), 'already');

        return match ($entry['event']) {
            StudentDisplay::ATTENDANCE => $already ? 'Attendance already marked' : 'Attendance marked',
            StudentDisplay::PAYMENT => 'Payment received',
            default => 'Welcome',
        };
    }

    private function gradeLabel(?string $grade): ?string
    {
        if ($grade === null || $grade === '') {
            return null;
        }

        return ctype_digit($grade) ? 'Grade ' . $grade : $grade;
    }
}
