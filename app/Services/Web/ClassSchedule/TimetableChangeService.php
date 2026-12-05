<?php

namespace App\Services\Web\ClassSchedule;

use App\Models\ClassHall;
use App\Models\ClassSchedule;
use App\Models\ClassSchedulePattern;
use App\Services\Branch\BranchAccessService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Change Timetable": a new day / time / hall for the classes of a branch
 * from a date (e.g. the new timetable from 5 Dec), up to an end date.
 *
 * For each changed weekly schedule (pattern):
 *  - the old pattern ends the day before the date (or, if it starts on /
 *    after the date, it is changed itself)
 *  - its schedules from the date that are still "scheduled" and have no
 *    attendance are removed; a day already started / held is kept
 *  - a new pattern from the date to the end date makes the new schedules
 *
 * Unchanged patterns can be continued to the end date too. Before anything
 * is saved, two classes in the same hall at the same time are refused.
 * Enrollments, fees, payments and attendance are not touched.
 */
class TimetableChangeService
{
    public const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    public function __construct(
        private BranchAccessService $branchAccess,
        private ClassSchedulePatternService $patterns
    ) {}

    public function branches(): Collection
    {
        return $this->branchAccess->getAccessibleBranches();
    }

    public function halls(int $branchId): Collection
    {
        return ClassHall::query()
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('hall_name')
            ->get(['id', 'hall_name', 'code']);
    }

    /** The weekly schedules of the branch's active classes that run on or after $from. */
    public function rows(int $branchId, Carbon $from): Collection
    {
        $this->assertBranch($branchId);

        return ClassSchedulePattern::query()
            ->with([
                'studentClass:id,class_name,grade_id,teacher_id,is_active',
                'studentClass.grade:id,grade_name',
                'studentClass.teacher:id,full_name',
                'categoryFee:id,class_category_id',
                'categoryFee.category:id,category_name',
                'hall:id,hall_name',
            ])
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->whereDate('end_date', '>=', $from->toDateString())
            ->whereHas('studentClass', fn ($q) => $q->where('is_active', true))
            ->get()
            ->sortBy(fn (ClassSchedulePattern $p) => sprintf(
                '%d %s %s',
                array_search(strtolower($p->class_day), self::DAYS, true),
                $p->start_time,
                $p->studentClass->class_name ?? ''
            ))
            ->values();
    }

    /**
     * @param  array<int, array{class_day: string, start_time: string, end_time: string, class_hall_id: ?int}>  $changes  pattern id => new values
     * @return array{changed: int, continued: int, removed: int, made: int}
     */
    public function apply(int $branchId, Carbon $from, Carbon $until, array $changes, bool $continueOthers): array
    {
        $this->assertBranch($branchId);
        $from = $from->copy()->startOfDay();
        $until = $until->copy()->startOfDay();

        if ($from->lt(Carbon::today())) {
            throw ValidationException::withMessages(['from' => 'The new timetable cannot start before today.']);
        }
        if ($until->lt($from)) {
            throw ValidationException::withMessages(['until' => 'The end date must be on or after the start date.']);
        }

        $rows = $this->rows($branchId, $from)->keyBy('id');
        $halls = $this->halls($branchId)->pluck('id')->map(fn ($id) => (int) $id)->all();

        // only the rows that really change
        $wanted = [];
        foreach ($changes as $patternId => $change) {
            $pattern = $rows->get((int) $patternId);
            if (!$pattern) {
                throw ValidationException::withMessages(['changes' => 'A class schedule is not in this branch any more. Open the page again.']);
            }

            $new = $this->clean($change, $pattern);
            if (!in_array($new['class_day'], self::DAYS, true)) {
                throw ValidationException::withMessages(['changes' => $this->label($pattern) . ': choose a day.']);
            }
            if ($new['end_time'] <= $new['start_time']) {
                throw ValidationException::withMessages(['changes' => $this->label($pattern) . ': the end time must be after the start time.']);
            }
            if ($new['class_hall_id'] !== null && !in_array($new['class_hall_id'], $halls, true)) {
                throw ValidationException::withMessages(['changes' => $this->label($pattern) . ': the hall is not in this branch.']);
            }

            if ($this->differs($pattern, $new)) {
                $wanted[$pattern->id] = $new;
            }
        }

        $this->assertNoHallClash($rows, $wanted);

        return DB::transaction(function () use ($rows, $wanted, $from, $until, $continueOthers) {
            $done = ['changed' => 0, 'continued' => 0, 'removed' => 0, 'made' => 0];

            foreach ($rows as $pattern) {
                if (isset($wanted[$pattern->id])) {
                    [$removed, $made] = $this->change($pattern, $wanted[$pattern->id], $from, $until);
                    $done['changed']++;
                    $done['removed'] += $removed;
                    $done['made'] += $made;
                } elseif ($continueOthers && $pattern->end_date->lt($until)) {
                    $before = $this->liveCount($pattern);
                    $pattern->update(['end_date' => $until->toDateString()]);
                    $this->patterns->generateRecurringSchedules($pattern);
                    $done['continued']++;
                    $done['made'] += $this->liveCount($pattern) - $before;
                }
            }

            return $done;
        });
    }

    /** @return array{0: int, 1: int} removed, made */
    private function change(ClassSchedulePattern $old, array $new, Carbon $from, Carbon $until): array
    {
        $values = [
            'class_day' => $new['class_day'],
            'start_time' => $new['start_time'],
            'end_time' => $new['end_time'],
            'class_hall_id' => $new['class_hall_id'],
            'end_date' => $until->toDateString(),
        ];

        // the old schedules from the date that were not held / started
        $removable = ClassSchedule::query()
            ->where('class_schedule_pattern_id', $old->id)
            ->whereDate('class_date', '>=', $from->toDateString())
            ->where('status', 'scheduled')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('student_attendances')
                ->whereColumn('student_attendances.class_schedule_id', 'class_schedules.id'));
        $removed = (clone $removable)->count();
        $removable->get()->each->delete();

        // days of the class that stay (started / held): no second class that day
        $keptDates = ClassSchedule::query()
            ->where('student_class_id', $old->student_class_id)
            ->where('class_category_fee_id', $old->class_category_fee_id)
            ->whereDate('class_date', '>=', $from->toDateString())
            ->pluck('class_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->all();

        if ($old->start_date->gte($from)) {
            $old->update($values);
            $pattern = $old;
        } else {
            $old->update(['end_date' => $from->copy()->subDay()->toDateString()]);
            $pattern = ClassSchedulePattern::create($values + [
                'branch_id' => $old->branch_id,
                'student_class_id' => $old->student_class_id,
                'class_category_fee_id' => $old->class_category_fee_id,
                'start_date' => $from->toDateString(),
                'is_active' => true,
                'note' => $old->note,
            ]);
        }

        $this->patterns->generateRecurringSchedules($pattern);

        // a day kept from the old timetable is that day's class
        if ($keptDates !== []) {
            ClassSchedule::query()
                ->where('class_schedule_pattern_id', $pattern->id)
                ->where('status', 'scheduled')
                ->whereIn(DB::raw('DATE(class_date)'), $keptDates)
                ->whereDoesntHave('studentAttendances')
                ->get()
                ->filter(fn (ClassSchedule $s) => ClassSchedule::query()
                    ->where('student_class_id', $s->student_class_id)
                    ->where('class_category_fee_id', $s->class_category_fee_id)
                    ->whereDate('class_date', $s->class_date)
                    ->where('id', '!=', $s->id)
                    ->exists())
                ->each->delete();
        }

        return [$removed, $this->liveCount($pattern)];
    }

    /**
     * Two classes in one hall at the same time (the new timetable, from the
     * date): refused, with the classes named.
     *
     * @param  Collection<int, ClassSchedulePattern>  $rows
     */
    private function assertNoHallClash(Collection $rows, array $wanted): void
    {
        $slots = $rows->map(function (ClassSchedulePattern $p) use ($wanted) {
            $new = $wanted[$p->id] ?? $this->clean([], $p);

            return $new + ['label' => $this->label($p), 'changed' => isset($wanted[$p->id])];
        })->filter(fn ($s) => $s['class_hall_id'] !== null)->values();

        $clashes = [];
        foreach ($slots as $i => $a) {
            foreach ($slots->slice($i + 1) as $b) {
                if (!$a['changed'] && !$b['changed']) {
                    continue;   // an old clash is not this change's problem
                }
                if ($a['class_hall_id'] === $b['class_hall_id']
                    && $a['class_day'] === $b['class_day']
                    && $a['start_time'] < $b['end_time']
                    && $b['start_time'] < $a['end_time']) {
                    $clashes[] = sprintf('%s and %s (%s %s-%s)', $a['label'], $b['label'], ucfirst($a['class_day']), substr($a['start_time'], 0, 5), substr($a['end_time'], 0, 5));
                }
            }
        }

        if ($clashes !== []) {
            throw ValidationException::withMessages([
                'changes' => 'Same hall at the same time: ' . implode('; ', array_slice($clashes, 0, 5)) . (count($clashes) > 5 ? ' ...' : ''),
            ]);
        }
    }

    private function clean(array $change, ClassSchedulePattern $p): array
    {
        $time = fn ($v, $fallback) => substr(Carbon::parse($v ?: $fallback)->format('H:i:s'), 0, 8);
        $hall = $change['class_hall_id'] ?? ($change === [] ? $p->class_hall_id : null);

        return [
            'class_day' => strtolower((string) ($change['class_day'] ?? $p->class_day)),
            'start_time' => $time($change['start_time'] ?? null, $p->start_time),
            'end_time' => $time($change['end_time'] ?? null, $p->end_time),
            'class_hall_id' => $hall !== null && $hall !== '' ? (int) $hall : null,
        ];
    }

    private function differs(ClassSchedulePattern $p, array $new): bool
    {
        return $new != $this->clean([], $p);
    }

    private function liveCount(ClassSchedulePattern $p): int
    {
        return ClassSchedule::query()->where('class_schedule_pattern_id', $p->id)->count();
    }

    private function label(ClassSchedulePattern $p): string
    {
        return trim(($p->studentClass->class_name ?? 'Class') . ' ' . ($p->categoryFee?->category?->category_name ? '(' . $p->categoryFee->category->category_name . ')' : ''));
    }

    private function assertBranch(int $branchId): void
    {
        if (!$this->branchAccess->canAccessBranch($branchId)) {
            abort(403, 'You do not have access to this branch.');
        }
    }
}
