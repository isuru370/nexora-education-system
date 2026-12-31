<?php

namespace App\Http\Requests\Web\StudentClass;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Add many classes": the same teacher / subject / medium for several grades,
 * each grade with its own name, percentages and a Normal fee per category.
 *
 * rows[grade_id][use|grade_id|class_name|teacher_percentage|organizer_percentage|institution_percentage]
 * rows[grade_id][fees][category_id] = fee (empty = this grade does not have it)
 * Rows are keyed by grade id, so an error points at its grade row.
 */
class StoreManyStudentClassesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Only the ticked grades are sent on */
    protected function prepareForValidation(): void
    {
        $rows = collect((array) $this->input('rows', []))
            ->filter(fn ($row) => is_array($row) && !empty($row['use']))
            ->map(function (array $row) {
                $row['fees'] = collect((array) ($row['fees'] ?? []))
                    ->filter(fn ($fee) => $fee !== null && trim((string) $fee) !== '')
                    ->all();

                return $row;
            })
            ->all();

        $this->merge(['rows' => $rows]);
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'class_type' => ['required', Rule::in(['online', 'offline', 'hybrid'])],
            'medium' => ['required', 'string', 'max:50'],
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'organizer_id' => ['nullable', 'integer', 'exists:organizers,id'],
            'is_active' => ['sometimes', 'boolean'],
            'payment_type' => ['sometimes', 'in:monthly,per_day'],

            'rows' => ['required', 'array', 'min:1', 'max:30'],
            'rows.*.grade_id' => ['required', 'integer', 'exists:grades,id'],
            'rows.*.class_name' => ['required', 'string', 'max:150'],
            'rows.*.teacher_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'rows.*.organizer_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'rows.*.institution_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'rows.*.fees' => ['required', 'array', 'min:1'],
            'rows.*.fees.*' => ['numeric', 'min:0', 'max:10000000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rows.required' => 'Tick at least one grade.',
            'rows.*.class_name.required' => 'Each grade needs a class name.',
            'rows.*.fees.required' => 'Each grade needs at least one category fee.',
            'rows.*.fees.*.numeric' => 'The fee must be a number.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $categories = \App\Models\ClassCategory::query()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id);

            foreach ((array) $this->input('rows', []) as $i => $row) {
                if ((int) ($row['grade_id'] ?? 0) !== (int) $i) {
                    $validator->errors()->add("rows.$i.grade_id", 'A grade row is wrong. Please reload the page.');
                }

                $teacher = (float) ($row['teacher_percentage'] ?? 0);
                $organizer = (float) ($row['organizer_percentage'] ?? 0);
                $institution = (float) ($row['institution_percentage'] ?? 0);

                if (round($teacher + $organizer + $institution, 2) !== 100.00) {
                    $validator->errors()->add("rows.$i.institution_percentage", 'Teacher, organizer and institution percentages must total 100%.');
                }

                if ($organizer > 0 && !$this->filled('organizer_id')) {
                    $validator->errors()->add('organizer_id', 'Choose the organizer: a grade has an organizer percentage.');
                }

                foreach (array_keys((array) ($row['fees'] ?? [])) as $categoryId) {
                    if (!$categories->contains((int) $categoryId)) {
                        $validator->errors()->add("rows.$i.fees", 'A category is not active. Please reload the page.');
                    }
                }
            }
        });
    }
}
