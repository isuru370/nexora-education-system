<?php

namespace App\Http\Controllers\Web\StudentClassEnrollment;

use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\Student;
use App\Services\Web\StudentClassEnrollment\QuickEnrollService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Quick enroll page (Admin / Branch Admin): one student, many classes.
 */
class QuickEnrollController extends Controller
{
    public function __construct(
        protected QuickEnrollService $service
    ) {}

    public function page()
    {
        return view('student-class-enrollments.quick', [
            'grades' => Grade::query()->orderBy('grade_name')->get(['id', 'grade_name'])
                ->sortBy('grade_name', SORT_NATURAL)->values(),
        ]);
    }

    public function student(Student $student): JsonResponse
    {
        return response()->json($this->service->studentCard($student));
    }

    public function classes(Request $request): JsonResponse
    {
        $data = $request->validate([
            'grade_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json($this->service->classes(
            isset($data['grade_id']) ? (int) $data['grade_id'] : null,
            (string) ($data['q'] ?? '')
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'enrolled_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.student_class_id' => ['required', 'integer', 'exists:student_classes,id'],
            'items.*.class_category_fee_id' => ['required', 'integer', 'exists:class_category_fees,id'],
            'items.*.class_category_fee_option_id' => ['nullable', 'integer', 'exists:class_category_fee_options,id'],
            'items.*.new_fee_option' => ['nullable', 'array'],
            'items.*.new_fee_option.label' => ['nullable', 'string', 'max:100'],
            'items.*.new_fee_option.fee' => ['required_with:items.*.new_fee_option', 'numeric', 'min:0', 'max:10000000'],
            'items.*.new_fee_option.reason' => ['nullable', 'string', 'max:200'],
            'items.*.is_free_card' => ['nullable', 'boolean'],
        ], [
            'items.required' => 'Choose at least one class.',
            'items.*.new_fee_option.fee.required_with' => 'Enter the new fee amount.',
        ]);

        foreach ($data['items'] as $i => $item) {
            if (empty($item['class_category_fee_option_id']) && empty($item['new_fee_option'])) {
                return response()->json(['message' => 'Choose a fee option for every class.', 'errors' => ["items.$i" => ['Choose a fee option.']]], 422);
            }
        }

        $student = Student::query()->findOrFail($data['student_id']);
        $enrollments = $this->service->enrollMany($student, $data['items'], $data['enrolled_at'] ?? null, $data['note'] ?? null);

        return response()->json([
            'message' => 'Enrolled into ' . $enrollments->count() . ' ' . ($enrollments->count() === 1 ? 'class' : 'classes') . '.',
            'student' => $this->service->studentCard($student->fresh()),
        ]);
    }
}
