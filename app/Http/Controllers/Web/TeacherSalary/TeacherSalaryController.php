<?php

namespace App\Http\Controllers\Web\TeacherSalary;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\TeacherSalary\PayTeacherSalaryRequest;
use App\Http\Requests\Web\TeacherSalary\StoreTeacherPaymentRequest;
use App\Http\Requests\Web\TeacherSalary\TeacherSalaryFilterRequest;
use App\Jobs\SendTeacherSalarySlip;
use App\Models\Teacher;
use App\Models\TeacherSalary;
use App\Models\ActivityLog;
use App\Support\SalaryDay;
use App\Support\TeacherSalaryEmail;
use App\Services\Web\TeacherSalary\TeacherSalaryPaymentService;
use App\Services\Web\TeacherSalary\TeacherSalaryService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class TeacherSalaryController extends Controller
{
    public function __construct(
        protected TeacherSalaryService $salaryService,
        protected TeacherSalaryPaymentService $paymentService
    ) {}

    /**
     * All teachers of a branch for a month.
     */
    public function index(TeacherSalaryFilterRequest $request)
    {
        // salary day: in the first days of a month the page opens on last month
        [$defaultYear, $defaultMonth] = SalaryDay::defaultMonth();
        $year = $request->year($defaultYear);
        $month = $request->month($request->filled('year') ? null : $defaultMonth);

        try {
            $branchId = $this->salaryService->resolveBranchId($request->branchId());
        } catch (DomainException $e) {
            abort(403, \App\Support\ErrorDetail::safe($e));
        }

        $data = $this->salaryService->monthlyIncome($branchId, $year, $month);

        return view('teacher-salaries.index', [
            'salaryRows' => $data['data'],
            'summary' => $data['summary'],
            'year' => $year,
            'month' => $month,
            'monthName' => $data['month_name'],
            'branch' => $data['branch'],
            'branchId' => $branchId,
            'branches' => $this->salaryService->branchOptions(),
            'salaryDay' => SalaryDay::rule(),
            'salaryDayEarliest' => SalaryDay::earliestFrom(),
            'salaryCutoff' => SalaryDay::cutoff($year, $month),
        ]);
    }

    /**
     * Salary day setting (Admin, whole institute). See App\Support\SalaryDay.
     */
    public function salaryDayUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'salary_day' => ['required', 'integer', 'min:0', 'max:' . SalaryDay::MAX_DAY],
            'salary_day_from' => ['nullable', 'date_format:Y-m'],
        ], [
            'salary_day.max' => 'Salary day must be between 1 and ' . SalaryDay::MAX_DAY . ' (0 = off).',
        ]);

        $old = SalaryDay::rule();

        try {
            $moved = SalaryDay::save((int) $validated['salary_day'], $validated['salary_day_from'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', \App\Support\ErrorDetail::safe($e));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Failed to save the salary day.');
        }

        $new = SalaryDay::rule();

        ActivityLog::create([
            'branch_id' => null,
            'table_name' => 'system_settings',
            'record_id' => 0,
            'action' => 'salary_day_updated',
            'old_values' => ['day' => $old['day'], 'from' => $old['from']],
            'new_values' => ['day' => $new['day'], 'from' => $new['from']] + $moved,
            'user_id' => auth()->id(),
        ]);

        $message = $new['enabled']
            ? 'Salary day saved: ' . $this->ordinal($new['day']) . ' of the next month, from '
                . \Carbon\Carbon::parse($new['from'] . '-01')->format('F Y') . ' salaries.'
            : 'Salary day is off. Salaries use the fees received in each month.';

        return back()->with('success', $message);
    }

    protected function ordinal(int $day): string
    {
        $suffix = ($day % 100 >= 11 && $day % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd'][$day % 10] ?? 'th');

        return $day . $suffix;
    }

    /**
     * One teacher's salary for a branch and month.
     * The filter form can change year / month / branch with query parameters.
     */
    public function show(TeacherSalaryFilterRequest $request, int $teacher, int $year, int $month)
    {
        $year = $request->year($year);
        $month = $this->validMonth($request->month($month));

        try {
            $branchId = $this->salaryService->resolveBranchId($request->branchId(), $teacher);
        } catch (DomainException $e) {
            return $this->toIndex($year, $month, \App\Support\ErrorDetail::safe($e));
        }

        return view('teacher-salaries.show', [
            'data' => $this->salaryService->getTeacherSalaryDetails($teacher, $branchId, $year, $month),
            'year' => $year,
            'month' => $month,
            'branchId' => $branchId,
            'branches' => $this->salaryService->branchOptions($teacher),
        ]);
    }

    public function teacherSalaryPaid(PayTeacherSalaryRequest $request, int $teacher): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $salary = $this->paymentService->paySalary(
                $teacher,
                (int) $validated['branch_id'],
                (int) $validated['year'],
                (int) $validated['month'],
                isset($validated['amount']) ? (float) $validated['amount'] : null,
                $validated['note'] ?? null
            );
        } catch (DomainException $e) {
            return back()->with('error', \App\Support\ErrorDetail::safe($e));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Failed to pay teacher salary.');
        }

        $message = 'Salary paid successfully.';

        // Settings > Notifications: email the slip to the teacher
        if (TeacherSalaryEmail::enabled()) {
            $message .= ' ' . $this->queueSlipEmail($salary);
        }

        return back()->with([
            'success' => $message,
            'slip_open' => true,
            'slip_teacher' => $teacher,
            'slip_year' => (int) $validated['year'],
            'slip_month' => (int) $validated['month'],
            'slip_branch' => (int) $validated['branch_id'],
        ]);
    }

    public function printSalarySlip(TeacherSalaryFilterRequest $request, int $teacher, int $year, int $month)
    {
        $month = $this->validMonth($month);

        try {
            $branchId = $this->salaryService->resolveBranchId($request->branchId(), $teacher);
        } catch (DomainException $e) {
            return $this->toIndex($year, $month, \App\Support\ErrorDetail::safe($e));
        }

        return view('teacher-salaries.salary-slip-exact', [
            'data' => $this->salaryService->salarySlip($teacher, $branchId, $year, $month),
        ]);
    }

    public function teacherPaymentStore(StoreTeacherPaymentRequest $request, int $teacher): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $this->paymentService->storePayment($teacher, (int) $validated['branch_id'], $validated);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', \App\Support\ErrorDetail::safe($e));
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Failed to add payment record.');
        }

        return back()->with('success', 'Payment record added successfully.');
    }

    public function paymentDetailsView(TeacherSalaryFilterRequest $request, int $teacher, int $year, int $month)
    {
        $month = $this->validMonth($month);

        try {
            $branchId = $this->salaryService->resolveBranchId($request->branchId(), $teacher);
        } catch (DomainException $e) {
            return $this->toIndex($year, $month, \App\Support\ErrorDetail::safe($e));
        }

        return view(
            'teacher-salaries.payment-details',
            $this->salaryService->teacherAllPayments($teacher, $branchId, $year, $month)
        );
    }

    public function paymentDelete(int $paymentId): RedirectResponse
    {
        try {
            $this->paymentService->deletePayment($paymentId);
        } catch (DomainException $e) {
            return back()->with('error', \App\Support\ErrorDetail::safe($e));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Failed to delete payment record.');
        }

        return back()->with('success', 'Payment record deleted successfully.');
    }

    public function teacherPaymentAndClassSummery(
        TeacherSalaryFilterRequest $request,
        int $teacher,
        int $year,
        int $month
    ) {
        $month = $this->validMonth($month);

        try {
            $branchId = $this->salaryService->resolveBranchId($request->branchId(), $teacher);
        } catch (DomainException $e) {
            return $this->toIndex($year, $month, \App\Support\ErrorDetail::safe($e));
        }

        return view('teacher-salaries.summary', [
            'data' => $this->salaryService->teacherPaymentAndClassSummary($teacher, $branchId, $year, $month),
            'teacherId' => $teacher,
            'year' => $year,
            'month' => $month,
            'branchId' => $branchId,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * "Email slip" on a paid salary (also when the setting is off).
     */
    public function emailSlip(TeacherSalaryFilterRequest $request, int $teacher, int $year, int $month): RedirectResponse
    {
        $month = $this->validMonth($month);

        try {
            $branchId = $this->salaryService->resolveBranchId($request->branchId(), $teacher);
        } catch (DomainException $e) {
            return $this->toIndex($year, $month, \App\Support\ErrorDetail::safe($e));
        }

        $salary = TeacherSalary::query()
            ->where('branch_id', $branchId)
            ->where('teacher_id', $teacher)
            ->where('salary_year', $year)
            ->where('salary_month', $month)
            ->where('status', 'paid')
            ->first();

        if (!$salary) {
            return back()->with('error', 'Pay the salary first, then email the slip.');
        }

        $email = TeacherSalaryEmail::addressOf(optional(Teacher::withTrashed()->find($teacher))->email);

        if (!$email) {
            return back()->with('error', 'This teacher has no email address. Add it on the teacher page first.');
        }

        SendTeacherSalarySlip::dispatch($salary->id, (int) auth()->id());

        return back()->with('success', "Salary slip will be emailed to {$email}.");
    }

    /** Queue the slip email; the sentence for the success message. */
    protected function queueSlipEmail(TeacherSalary $salary): string
    {
        $email = TeacherSalaryEmail::addressOf(optional(Teacher::withTrashed()->find($salary->teacher_id))->email);

        if (!$email) {
            return 'Teacher has no email, slip not sent.';
        }

        SendTeacherSalarySlip::dispatch($salary->id, (int) auth()->id());

        return "Salary slip will be emailed to {$email}.";
    }

    protected function validMonth(int $month): int
    {
        abort_if($month < 1 || $month > 12, 404);

        return $month;
    }

    protected function toIndex(int $year, int $month, string $message): RedirectResponse
    {
        return redirect()
            ->route('teacher-salaries.index', ['year' => $year, 'month' => $month])
            ->with('error', $message);
    }
}