<?php

namespace App\Services\Web\BulkSms;

use App\Models\Grade;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\SmsService;
use Illuminate\Support\Facades\DB;

/**
 * Bulk SMS: whose guardians get the message.
 *
 *   who:      all | grades (grade ids) | teachers (teacher ids: students in their classes now)
 *   status:   active | inactive | all
 *
 * One SMS per guardian number (brothers and sisters: one).
 */
class BulkSmsAudience
{
    public const WHO = ['all', 'grades', 'teachers'];

    public const STATUS = ['active', 'inactive', 'all'];

    /**
     * @return array{students:int, numbers:array<int,string>, recipients:int, no_number:int, same_number:int, label:string}
     */
    public function resolve(array $filters): array
    {
        $who = in_array($filters['who'] ?? 'all', self::WHO, true) ? $filters['who'] : 'all';
        $status = in_array($filters['status'] ?? 'active', self::STATUS, true) ? $filters['status'] : 'active';
        $ids = array_values(array_unique(array_map('intval', (array) ($filters['ids'] ?? []))));

        $query = Student::query()
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false));

        if ($who === 'grades') {
            $query->whereIn('grade_id', $ids ?: [0]);
        }

        if ($who === 'teachers') {
            $query->whereIn('id', DB::table('student_class_enrollments as e')
                ->join('student_classes as c', 'c.id', '=', 'e.student_class_id')
                ->whereIn('c.teacher_id', $ids ?: [0])
                ->where('e.is_active', true)
                ->when(\Illuminate\Support\Facades\Schema::hasColumn('student_class_enrollments', 'deleted_at'), fn ($q) => $q->whereNull('e.deleted_at'))
                ->select('e.student_id'));
        }

        $mobiles = $query->pluck('guardian_mobile');

        $numbers = [];
        $noNumber = 0;
        foreach ($mobiles as $mobile) {
            $number = SmsService::mobile($mobile);
            if ($number === '') {
                $noNumber++;
                continue;
            }
            $numbers[$number] = true;
        }

        $students = $mobiles->count();
        $recipients = count($numbers);

        return [
            'students' => $students,
            // array keys of digits become int in PHP: back to text
            'numbers' => array_map('strval', array_keys($numbers)),
            'recipients' => $recipients,
            'no_number' => $noNumber,
            'same_number' => $students - $noNumber - $recipients,
            'label' => $this->label($who, $status, $ids),
        ];
    }

    private function label(string $who, string $status, array $ids): string
    {
        $text = match ($who) {
            'grades' => 'Grades: ' . Grade::query()->whereIn('id', $ids)->orderBy('grade_name')->pluck('grade_name')
                ->map(fn ($g) => ctype_digit((string) $g) ? "Grade {$g}" : $g)->implode(', '),
            'teachers' => 'Teachers: ' . Teacher::query()->whereIn('id', $ids)->orderBy('full_name')->pluck('full_name')->implode(', '),
            default => 'All students',
        };

        return mb_substr($text . ' (' . ucfirst($status) . ')', 0, 255);
    }
}
