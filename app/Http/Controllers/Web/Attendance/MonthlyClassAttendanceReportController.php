<?php

namespace App\Http\Controllers\Web\Attendance;

use App\Exports\Web\Attendance\MonthlyClassAttendanceReportExport;
use App\Http\Controllers\Controller;
use App\Models\ClassCategoryFee;
use App\Models\StudentClass;
use App\Services\Branch\BranchAccessService;
use App\Services\Web\Attendance\MonthlyClassAttendanceReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Monthly class attendance, by class and category. Admin and branch admin
 * (a branch admin sees only the classes of his branches). One class and one
 * category can be picked; Excel and PDF (day by day, landscape).
 */
class MonthlyClassAttendanceReportController extends Controller
{
    public function __construct(
        protected MonthlyClassAttendanceReportService $reportService,
        protected BranchAccessService $branchAccessService
    ) {}

    public function index(Request $request)
    {
        $input = $this->input($request);

        $report = $this->reportService->generate($input['month'], $input['class_id'], $input['category_fee_id'], $input['branch_ids']);

        $availableMonths = collect();
        for ($i = 0; $i < 12; $i++) {
            $date = now()->startOfMonth()->subMonths($i);
            $availableMonths->push(['value' => $date->format('Y-m-d'), 'label' => $date->format('F Y')]);
        }

        return view('monthly-class-attendance-report.index', [
            'report' => $report,
            'month' => $input['month'],
            'availableMonths' => $availableMonths,
            'classOptions' => $this->classOptions($input['branch_ids']),
            'classId' => $input['class_id'],
            'categoryFeeId' => $input['category_fee_id'],
            'filterQuery' => $input['query'],
        ]);
    }

    /**
     * Excel, for the picked month / class / category.
     */
    public function export(Request $request)
    {
        $input = $this->input($request);

        return Excel::download(
            new MonthlyClassAttendanceReportExport($input['month'], $input['class_id'], $input['category_fee_id'], $input['branch_ids']),
            $this->fileName($input, 'xlsx')
        );
    }

    /**
     * PDF, landscape: a page per class category, a column per class day.
     */
    public function pdf(Request $request)
    {
        $input = $this->input($request);

        $report = $this->reportService->generate($input['month'], $input['class_id'], $input['category_fee_id'], $input['branch_ids']);

        return Pdf::loadView('pdf.attendance.monthly-class-attendance', ['report' => $report])
            ->setPaper('a4', 'landscape')
            ->download($this->fileName($input, 'pdf'));
    }

    /**
     * @return array{month: string, class_id: ?int, category_fee_id: ?int, branch_ids: ?Collection, query: array}
     */
    protected function input(Request $request): array
    {
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m-d'],
            'class_id' => ['nullable', 'integer'],
            'category_fee_id' => ['nullable', 'integer'],
        ]);

        $month = Carbon::createFromFormat('Y-m-d', $request->input('month', now()->startOfMonth()->format('Y-m-d')))
            ->startOfMonth()
            ->format('Y-m-d');

        $branchIds = $this->branchIds();
        $classId = $request->filled('class_id') ? (int) $request->input('class_id') : null;
        $categoryFeeId = $request->filled('category_fee_id') ? (int) $request->input('category_fee_id') : null;

        if ($classId !== null) {
            $class = StudentClass::query()->find($classId);
            abort_unless($class && ($branchIds === null || $branchIds->contains((int) $class->branch_id)), 403);
        }

        // a category is only taken with its own class
        if ($categoryFeeId !== null) {
            $fee = ClassCategoryFee::query()->find($categoryFeeId);
            $categoryFeeId = $fee && $classId !== null && (int) $fee->student_class_id === $classId ? $categoryFeeId : null;
        }

        return [
            'month' => $month,
            'class_id' => $classId,
            'category_fee_id' => $categoryFeeId,
            'branch_ids' => $branchIds,
            'query' => array_filter(['month' => $month, 'class_id' => $classId, 'category_fee_id' => $categoryFeeId]),
        ];
    }

    /**
     * null = all branches (admin); a branch admin gets his branches.
     */
    protected function branchIds(): ?Collection
    {
        $role = strtoupper((string) optional(optional(auth()->user())->userType)->code);

        if (in_array($role, ['SUPER_ADMIN', 'ADMIN'], true)) {
            return null;
        }

        return $this->branchAccessService->getBranchIds()->map(fn ($id) => (int) $id)->values();
    }

    /**
     * Active classes with their categories, for the dropdowns.
     */
    protected function classOptions(?Collection $branchIds): Collection
    {
        return StudentClass::query()
            ->where('is_active', true)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->with(['grade:id,grade_name', 'categoryFees' => fn ($query) => $query->with('category:id,category_name')->orderBy('id')])
            ->orderBy('class_name')
            ->get(['id', 'class_name', 'grade_id', 'branch_id'])
            ->map(fn (StudentClass $class) => [
                'id' => $class->id,
                'name' => trim($class->class_name . ' ' . (optional($class->grade)->grade_name ? '(' . $class->grade->grade_name . ')' : '')),
                'categories' => $class->categoryFees
                    ->filter(fn ($fee) => $fee->category)
                    ->map(fn ($fee) => ['id' => $fee->id, 'name' => $fee->category->category_name])
                    ->values(),
            ]);
    }

    protected function fileName(array $input, string $extension): string
    {
        $name = 'class-attendance-' . Carbon::parse($input['month'])->format('Y-m');

        if ($input['class_id']) {
            $class = StudentClass::query()->find($input['class_id']);
            $name .= '-' . Str::slug((string) optional($class)->class_name);
        }

        if ($input['category_fee_id']) {
            $fee = ClassCategoryFee::query()->with('category')->find($input['category_fee_id']);
            $name .= '-' . Str::slug((string) optional(optional($fee)->category)->category_name);
        }

        return $name . '.' . $extension;
    }
}
