<?php

namespace App\Http\Controllers\Web\ClassSchedule;

use App\Http\Controllers\Controller;
use App\Services\Web\ClassSchedule\TimetableChangeService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Class Schedule > Change Timetable (Admin, Branch Admin): a new day / time
 * / hall for a branch's classes from a date. See TimetableChangeService.
 */
class TimetableChangeController extends Controller
{
    public function __construct(private TimetableChangeService $timetable) {}

    public function index(Request $request): View
    {
        $branches = $this->timetable->branches();
        $branchId = (int) ($request->integer('branch_id') ?: $branches->first()?->id);
        $from = $this->date($request->input('from'), Carbon::today());
        $until = $this->date($request->input('until'), $from->copy()->endOfYear()->addYear());

        return view('class_schedules.timetable', [
            'branches' => $branches,
            'branchId' => $branchId,
            'from' => $from,
            'until' => $until,
            'rows' => $branchId ? $this->timetable->rows($branchId, $from) : collect(),
            'halls' => $branchId ? $this->timetable->halls($branchId) : collect(),
            'days' => TimetableChangeService::DAYS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'from' => ['required', 'date'],
            'until' => ['required', 'date', 'after_or_equal:from'],
            'continue_others' => ['nullable', 'boolean'],
            'changes' => ['nullable', 'array'],
            'changes.*.class_day' => ['required', 'string'],
            'changes.*.start_time' => ['required', 'date_format:H:i'],
            'changes.*.end_time' => ['required', 'date_format:H:i'],
            'changes.*.class_hall_id' => ['nullable', 'integer'],
        ]);

        $done = $this->timetable->apply(
            (int) $validated['branch_id'],
            Carbon::parse($validated['from']),
            Carbon::parse($validated['until']),
            $validated['changes'] ?? [],
            (bool) ($validated['continue_others'] ?? false)
        );

        $back = ['branch_id' => $validated['branch_id'], 'from' => $validated['from'], 'until' => $validated['until']];

        if ($done['changed'] === 0 && $done['continued'] === 0) {
            return redirect()->route('class-schedules.timetable', $back)->with('warning', 'Nothing changed.');
        }

        return redirect()->route('class-schedules.timetable', $back)->with('success', sprintf(
            'New timetable saved from %s: %d class schedule(s) changed, %d continued to %s, %d old day(s) removed.',
            Carbon::parse($validated['from'])->format('d M Y'),
            $done['changed'],
            $done['continued'],
            Carbon::parse($validated['until'])->format('d M Y'),
            $done['removed']
        ));
    }

    private function date(?string $value, Carbon $fallback): Carbon
    {
        try {
            return $value ? Carbon::parse($value)->startOfDay() : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
