<?php

namespace App\Services\Web\StudentClassEnrollment;

use App\Models\Student;
use App\Models\StudentClass;
use App\Models\StudentClassEnrollment;
use App\Services\Branch\BranchAccessService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Quick enroll page: find a student, see their classes, tick classes
 * (category + fee option as buttons), save them all at once.
 * Every class is enrolled by StudentClassEnrollmentService::create().
 */
class QuickEnrollService
{
    public function __construct(
        protected BranchAccessService $branchAccess,
        protected StudentClassEnrollmentService $enrollments
    ) {}

    /** The student card: photo, name, grade and the classes they are in now. */
    public function studentCard(Student $student): array
    {
        abort_unless($this->branchAccess->canAccessBranch((int) $student->branch_id), 403);

        $student->loadMissing('grade:id,grade_name');

        $enrollments = StudentClassEnrollment::query()
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->with([
                'studentClass:id,class_name',
                'classCategoryFee.category:id,category_name',
                'classCategoryFeeOption:id,label,fee',
            ])
            ->get()
            ->map(fn (StudentClassEnrollment $enrollment) => [
                'student_class_id' => (int) $enrollment->student_class_id,
                'class_category_fee_id' => (int) $enrollment->class_category_fee_id,
                'class_name' => optional($enrollment->studentClass)->class_name,
                'category_name' => optional(optional($enrollment->classCategoryFee)->category)->category_name,
                'option_label' => optional($enrollment->classCategoryFeeOption)->label,
                'fee' => (float) optional($enrollment->classCategoryFeeOption)->fee,
                'is_free_card' => (bool) $enrollment->is_free_card,
            ])
            ->values();

        return [
            'id' => $student->id,
            'custom_id' => $student->custom_id,
            'name' => trim((string) $student->full_name) ?: trim((string) $student->initial_name),
            'initial_name' => $student->initial_name,
            'grade_id' => $student->grade_id ? (int) $student->grade_id : null,
            'grade_name' => optional($student->grade)->grade_name,
            'photo' => $this->photoUrl($student),
            'is_active' => (bool) $student->is_active,
            'enrollments' => $enrollments,
        ];
    }

    /**
     * Active classes (of the user's branches) with their active categories
     * and fee options. One grade, or all grades with a search word.
     */
    public function classes(?int $gradeId, string $search = ''): Collection
    {
        $search = trim($search);

        return StudentClass::query()
            ->whereIn('branch_id', $this->branchAccess->getBranchIdArray())
            ->where('is_active', true)
            ->when($gradeId, fn ($query) => $query->where('grade_id', $gradeId))
            ->when($search !== '', fn ($query) => $query->where('class_name', 'like', "%{$search}%"))
            ->with([
                'teacher:id,full_name',
                'subject:id,subject_name',
                'grade:id,grade_name',
                'branch:id,name',
                'categoryFees' => fn ($query) => $query->where('is_active', true)
                    ->with([
                        'category:id,category_name',
                        'feeOptions' => fn ($options) => $options->where('is_active', true)
                            ->orderByDesc('is_default')->orderByDesc('fee'),
                    ])
                    ->orderBy('class_category_id'),
            ])
            ->orderBy('class_name')
            ->limit(80)
            ->get()
            ->map(fn (StudentClass $class) => [
                'id' => $class->id,
                'class_name' => $class->class_name,
                'medium' => $class->medium,
                'teacher' => optional($class->teacher)->full_name,
                'subject' => optional($class->subject)->subject_name,
                'grade' => optional($class->grade)->grade_name,
                'branch' => optional($class->branch)->name,
                'categories' => $class->categoryFees->map(fn ($categoryFee) => [
                    'id' => $categoryFee->id,
                    'name' => optional($categoryFee->category)->category_name ?? 'Category',
                    'options' => $categoryFee->feeOptions->map(fn ($option) => [
                        'id' => $option->id,
                        'label' => $option->label,
                        'fee' => (float) $option->fee,
                        'is_default' => (bool) $option->is_default,
                    ])->values(),
                ])->filter(fn ($category) => $category['options']->isNotEmpty())->values(),
            ])
            ->filter(fn ($class) => $class['categories']->isNotEmpty())
            ->values();
    }

    /**
     * Enroll one student into several classes. All or nothing: an error
     * names the class (items.N.*).
     *
     * @param  array<int, array{student_class_id: int, class_category_fee_id: int, class_category_fee_option_id?: ?int, new_fee_option?: ?array, is_free_card?: bool}>  $items
     * @return Collection<int, StudentClassEnrollment>
     *
     * @throws ValidationException
     */
    public function enrollMany(Student $student, array $items, ?string $enrolledAt, ?string $note = null): Collection
    {
        abort_unless($this->branchAccess->canAccessBranch((int) $student->branch_id), 403);

        return DB::transaction(function () use ($student, $items, $enrolledAt, $note) {
            $done = collect();

            foreach (array_values($items) as $i => $item) {
                try {
                    $done->push($this->enrollments->create([
                        'student_id' => $student->id,
                        'student_class_id' => (int) $item['student_class_id'],
                        'class_category_fee_id' => (int) $item['class_category_fee_id'],
                        'class_category_fee_option_id' => $item['class_category_fee_option_id'] ?? null,
                        'new_fee_option' => $item['new_fee_option'] ?? null,
                        'is_free_card' => !empty($item['is_free_card']),
                        'enrolled_at' => $enrolledAt ?: now()->toDateString(),
                        'note' => $note,
                    ]));
                } catch (ValidationException $e) {
                    $className = StudentClass::query()->whereKey($item['student_class_id'])->value('class_name') ?? 'Class';

                    throw ValidationException::withMessages([
                        "items.$i" => $className . ': ' . collect($e->errors())->flatten()->first(),
                    ]);
                }
            }

            return $done;
        });
    }

    protected function photoUrl(Student $student): string
    {
        if (!empty($student->img_url)) {
            return Str::startsWith($student->img_url, ['http://', 'https://'])
                ? $student->img_url
                : (Str::startsWith($student->img_url, 'uploads/')
                    ? asset('storage/' . $student->img_url)
                    : asset($student->img_url));
        }

        return $student->gender === 'female' ? asset('images/female.png') : asset('images/male.png');
    }
}
