<?php

namespace App\Services\Web\ClassSchedule;

use App\Models\ClassAutoStop;
use App\Services\Branch\BranchAccessService;
use App\Services\Web\ClassPromotion\PromoteClassService;
use App\Services\Web\GradeClosure\CloseGradeService;
use App\Support\ClassAutoStopRule;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A class whose last N class days in a row were all cancelled (by a person,
 * or by the 3-hours rule because nobody came) is stopped by the nightly
 * job (php artisan classes:stop-cancelled):
 *
 *  - the class: is_active and is_ongoing off
 *  - its weekly schedules (patterns): inactive
 *  - its class days from today that are still "scheduled": cancelled (REASON)
 *
 * Enrollments, payments and attendance are not touched. What changed is
 * saved in class_auto_stops, so Admin / Branch Admin can make the class
 * active again as it was (Academic > Stopped Classes).
 *
 * Days cancelled by Promote Class / Close Batch, or by this job, are not
 * counted; nor days before the class was made active again.
 */
class ClassAutoStopService
{
    public const REASON = 'Stopped: class days cancelled in a row';

    private const NOT_COUNTED = [PromoteClassService::CANCEL_REASON, CloseGradeService::REASON, self::REASON];

    public function __construct(private BranchAccessService $branchAccess) {}

    /** Nightly: stop the classes that qualify. @return Collection<int, ClassAutoStop> */
    public function run(?Carbon $today = null, bool $dryRun = false): Collection
    {
        $days = ClassAutoStopRule::days();
        if ($days < 1) {
            return collect();
        }

        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $stopped = collect();

        $classes = DB::table('student_classes')
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->get(['id', 'branch_id', 'is_ongoing']);

        foreach ($classes as $class) {
            $check = $this->check((int) $class->id, $days, $today);
            if ($check !== null) {
                $stopped->push($dryRun ? (object) (['student_class_id' => (int) $class->id] + $check) : $this->stop($class, $check, $today));
            }
        }

        return $stopped;
    }

    /**
     * The class's last $days class days before today, if all were cancelled.
     *
     * @return array{first: string, last: string, last_held: ?string}|null
     */
    public function check(int $classId, int $days, Carbon $today): ?array
    {
        $since = DB::table('class_auto_stops')
            ->where('student_class_id', $classId)
            ->whereNotNull('reactivated_at')
            ->max('reactivated_at');

        $recent = DB::table('class_schedules')
            ->whereNull('deleted_at')
            ->where('student_class_id', $classId)
            ->whereDate('class_date', '<', $today->toDateString())
            ->when($since, fn ($q) => $q->whereDate('class_date', '>', Carbon::parse($since)->toDateString()))
            ->where(fn ($q) => $q->whereNull('cancel_reason')->orWhereNotIn('cancel_reason', self::NOT_COUNTED))
            ->orderByDesc('class_date')
            ->orderByDesc('start_time')
            ->limit($days)
            ->get(['class_date', 'status']);

        if ($recent->count() < $days || $recent->contains(fn ($s) => $s->status !== 'cancelled')) {
            return null;
        }

        $lastHeld = DB::table('class_schedules')
            ->whereNull('deleted_at')
            ->where('student_class_id', $classId)
            ->whereIn('status', ['completed', 'ongoing'])
            ->max('class_date');

        return [
            'first' => Carbon::parse($recent->last()->class_date)->toDateString(),
            'last' => Carbon::parse($recent->first()->class_date)->toDateString(),
            'last_held' => $lastHeld ? Carbon::parse($lastHeld)->toDateString() : null,
        ];
    }

    private function stop(object $class, array $check, Carbon $today): ClassAutoStop
    {
        return DB::transaction(function () use ($class, $check, $today) {
            $now = now();

            $patternIds = DB::table('class_schedule_patterns')
                ->whereNull('deleted_at')
                ->where('student_class_id', $class->id)
                ->where('is_active', true)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();

            $scheduleIds = DB::table('class_schedules')
                ->whereNull('deleted_at')
                ->where('student_class_id', $class->id)
                ->where('status', 'scheduled')
                ->whereDate('class_date', '>=', $today->toDateString())
                ->pluck('id')->map(fn ($id) => (int) $id)->all();

            DB::table('class_schedule_patterns')->whereIn('id', $patternIds)->update(['is_active' => false, 'updated_at' => $now]);
            foreach (array_chunk($scheduleIds, 500) as $ids) {
                DB::table('class_schedules')->whereIn('id', $ids)->update([
                    'status' => 'cancelled',
                    'cancel_reason' => self::REASON,
                    'cancelled_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            DB::table('student_classes')->where('id', $class->id)->update(['is_active' => false, 'is_ongoing' => false, 'updated_at' => $now]);

            return ClassAutoStop::create([
                'branch_id' => $class->branch_id,
                'student_class_id' => $class->id,
                'cancelled_days' => ClassAutoStopRule::days(),
                'first_cancelled_date' => $check['first'],
                'last_cancelled_date' => $check['last'],
                'last_held_date' => $check['last_held'],
                'changes' => [
                    'was_ongoing' => (bool) $class->is_ongoing,
                    'pattern_ids' => $patternIds,
                    'schedule_ids' => $scheduleIds,
                ],
                'status' => ClassAutoStop::STOPPED,
                'stopped_at' => $now,
            ]);
        });
    }

    /** Make the class active again as it was; its class days from today are back. */
    public function reactivate(ClassAutoStop $stop, ?int $userId = null): void
    {
        $this->assertBranch((int) $stop->branch_id);

        if ($stop->status !== ClassAutoStop::STOPPED) {
            throw ValidationException::withMessages(['stop' => 'This class is already active again.']);
        }

        DB::transaction(function () use ($stop, $userId) {
            $now = now();
            $changes = $stop->changes ?? [];

            DB::table('student_classes')->where('id', $stop->student_class_id)->update([
                'is_active' => true,
                'is_ongoing' => (bool) ($changes['was_ongoing'] ?? false),
                'updated_at' => $now,
            ]);
            DB::table('class_schedule_patterns')->whereIn('id', $changes['pattern_ids'] ?? [])
                ->update(['is_active' => true, 'updated_at' => $now]);

            foreach (array_chunk($changes['schedule_ids'] ?? [], 500) as $ids) {
                DB::table('class_schedules')
                    ->whereIn('id', $ids)
                    ->where('status', 'cancelled')
                    ->where('cancel_reason', self::REASON)
                    ->whereDate('class_date', '>=', Carbon::today()->toDateString())
                    ->update(['status' => 'scheduled', 'cancel_reason' => null, 'cancelled_at' => null, 'updated_at' => $now]);
            }

            $stop->update(['status' => ClassAutoStop::REACTIVATED, 'reactivated_by' => $userId, 'reactivated_at' => $now]);
        });
    }

    /** For the page: the user's branches. */
    public function list(?string $status = null): Collection
    {
        return ClassAutoStop::query()
            ->with(['studentClass:id,class_name,grade_id,teacher_id,is_active', 'studentClass.grade:id,grade_name', 'studentClass.teacher:id,full_name', 'branch:id,name', 'reactivatedBy:id,name'])
            ->whereIn('branch_id', $this->branchAccess->getBranchIds())
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->limit(300)
            ->get();
    }

    public function stoppedCount(): int
    {
        return ClassAutoStop::query()
            ->whereIn('branch_id', $this->branchAccess->getBranchIds())
            ->where('status', ClassAutoStop::STOPPED)
            ->count();
    }

    private function assertBranch(int $branchId): void
    {
        if (!$this->branchAccess->canAccessBranch($branchId)) {
            abort(403, 'You do not have access to this branch.');
        }
    }
}
