<?php

namespace App\Services\Web\CashClosing;

use App\Models\ActivityLog;
use App\Models\AdmissionPayment;
use App\Models\CashSession;
use App\Models\CoursePayment;
use App\Models\ExtraIncome;
use App\Models\InstitutePayment;
use App\Models\OrganizerPayment;
use App\Models\Payment;
use App\Models\TeacherPayment;
use App\Models\User;
use App\Services\Branch\BranchAccessService;
use App\Services\Web\Report\PaymentReportQuery;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cash closing (feature "cash_closing"), one drawer per cashier:
 *
 *  open (float) -> money in / out recorded BY THIS USER in this branch while
 *  it is open -> close (count the notes, difference + reason) -> an admin /
 *  branch admin receives the money. Admin can reopen a closed one.
 *
 * Cash in:  class fees, admission fees, course fees (cash), extra income
 * Cash out: institute expenses, teacher advances, organizer payments
 * Teacher salaries are not from the drawer (the owner pays them).
 * Deductions are not cash, so they are not counted.
 * Card / bank / online payments are shown, but are not in the drawer.
 *
 * Records are matched by who recorded them (user_id) and when they were
 * recorded (created_at), not by copying them.
 */
class CashClosingService
{
    /** Sri Lankan notes and coins counted at closing */
    public const DENOMINATIONS = [5000, 2000, 1000, 500, 100, 50, 20, 10, 5, 2, 1];

    public const IN = [
        'class_fees' => 'Class fees (cash)',
        'admission_fees' => 'Admission fees (cash)',
        'course_fees' => 'Course fees (cash)',
        'extra_income' => 'Extra income',
    ];

    public const OUT = [
        'institute_expenses' => 'Institute expenses',
        'teacher_advances' => 'Teacher advances',
        'organizer_payments' => 'Organizer payments',
    ];

    public function __construct(
        protected BranchAccessService $branchAccess
    ) {}

    public function openSessionOf(int $userId): ?CashSession
    {
        return CashSession::query()
            ->where('user_id', $userId)
            ->where('status', CashSession::STATUS_OPEN)
            ->latest('id')
            ->first();
    }

    /**
     * @throws DomainException
     */
    public function open(User $user, int $branchId, float $float, ?string $note = null): CashSession
    {
        $this->assertBranch($branchId);

        if ($float < 0) {
            throw new DomainException('Opening cash cannot be less than zero.');
        }

        return DB::transaction(function () use ($user, $branchId, $float, $note) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            if ($this->openSessionOf($user->id)) {
                throw new DomainException('Your cash drawer is already open. Close it first.');
            }

            return CashSession::create([
                'branch_id' => $branchId,
                'user_id' => $user->id,
                'opened_at' => now(),
                'opening_float' => round($float, 2),
                'open_note' => $note,
                'status' => CashSession::STATUS_OPEN,
            ]);
        });
    }

    /**
     * Money of a drawer up to $until (default: closing time, or now).
     *
     * @return array{in: array<string, array{label: string, count: int, amount: float}>, out: array<string, array{label: string, count: int, amount: float}>, non_cash: array<string, float>, opening_float: float, cash_in: float, cash_out: float, expected: float}
     */
    public function summary(CashSession $session, ?Carbon $until = null): array
    {
        $from = $session->opened_at;
        $until ??= $session->closed_at ?? now();
        $userId = (int) $session->user_id;
        $branchId = (int) $session->branch_id;

        $window = fn (Builder $query, string $column = 'created_at') => $query
            ->where($query->getModel()->getTable() . '.user_id', $userId)
            ->whereBetween($query->getModel()->getTable() . '.' . $column, [$from, $until]);

        $line = fn (Builder $query, string $sum = 'amount') => [
            'count' => (int) (clone $query)->count(),
            'amount' => round((float) (clone $query)->sum($sum), 2),
        ];

        $in = [
            'class_fees' => $line($window(Payment::query()->where('status', 'completed')->where('branch_id', $branchId)->where('payment_method', 'cash'))),
            'admission_fees' => $line($window(AdmissionPayment::query()->where('status', 'paid')->where('branch_id', $branchId)->where('payment_method', 'cash'))),
            'course_fees' => feature('courses')
                ? $line($window(CoursePayment::query()->where('status', 'completed')->where('branch_id', $branchId)->where('payment_method', 'cash')))
                : ['count' => 0, 'amount' => 0.0],
            'extra_income' => $line($window(ExtraIncome::query()->where('status', 'received')->where('branch_id', $branchId))),
        ];

        $out = [
            'institute_expenses' => $line($window(InstitutePayment::query()->where('status', 'paid')->where('branch_id', $branchId))),
            'teacher_advances' => $line($window(TeacherPayment::query()->where('status', 'paid')
                ->whereIn('payment_type', PaymentReportQuery::TEACHER_CASH_TYPES)->where('branch_id', $branchId))),
            'organizer_payments' => $line($window(OrganizerPayment::query()->where('status', 'paid')
                ->whereIn('payment_type', PaymentReportQuery::ORGANIZER_CASH_TYPES)->where('branch_id', $branchId))),
        ];

        // not in the drawer, shown so the cashier sees the whole day
        $nonCash = $window(Payment::query()->where('status', 'completed')->where('branch_id', $branchId)->where('payment_method', '!=', 'cash'))
            ->groupBy('payment_method')
            ->selectRaw('payment_method, SUM(amount) as total')
            ->pluck('total', 'payment_method')
            ->map(fn ($total) => round((float) $total, 2))
            ->all();

        foreach ($in as $key => $row) {
            $in[$key] = ['label' => self::IN[$key]] + $row;
        }
        foreach ($out as $key => $row) {
            $out[$key] = ['label' => self::OUT[$key]] + $row;
        }

        $float = round((float) $session->opening_float, 2);
        $cashIn = round(array_sum(array_column($in, 'amount')), 2);
        $cashOut = round(array_sum(array_column($out, 'amount')), 2);

        return [
            'in' => $in,
            'out' => $out,
            'non_cash' => $nonCash,
            'opening_float' => $float,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected' => round($float + $cashIn - $cashOut, 2),
        ];
    }

    /**
     * @param  array<int|string, int|string|null>  $counts  note => how many
     *
     * @throws DomainException
     */
    public function close(CashSession $session, User $user, array $counts, ?string $note = null): CashSession
    {
        return DB::transaction(function () use ($session, $user, $counts, $note) {
            $session = CashSession::query()->lockForUpdate()->findOrFail($session->id);

            if ((int) $session->user_id !== (int) $user->id) {
                throw new DomainException('Only the cashier who opened this drawer can close it.');
            }

            if (!$session->isOpen()) {
                throw new DomainException('This cash drawer is already closed.');
            }

            $denominations = [];
            $counted = 0;
            foreach (self::DENOMINATIONS as $value) {
                $pieces = max((int) ($counts[$value] ?? 0), 0);
                if ($pieces > 0) {
                    $denominations[(string) $value] = $pieces;
                    $counted += $value * $pieces;
                }
            }

            $closedAt = now();
            $summary = $this->summary($session, $closedAt);
            $difference = round($counted - $summary['expected'], 2);
            $note = $note !== null ? trim($note) : null;

            if (abs($difference) >= 0.01 && !$note) {
                throw new DomainException('Counted cash is LKR ' . number_format($difference, 2)
                    . ' ' . ($difference > 0 ? 'more' : 'less') . ' than expected. Write the reason before closing.');
            }

            $session->fill([
                'closed_at' => $closedAt,
                'cash_in' => $summary['cash_in'],
                'cash_out' => $summary['cash_out'],
                'expected_cash' => $summary['expected'],
                'counted_cash' => $counted,
                'difference' => $difference,
                'denominations' => $denominations,
                'lines' => ['in' => $summary['in'], 'out' => $summary['out'], 'non_cash' => $summary['non_cash']],
                'close_note' => $note ?: null,
                'status' => CashSession::STATUS_CLOSED,
            ])->save();

            return $session;
        });
    }

    /**
     * Admin / branch admin took the money of a closed drawer.
     *
     * @throws DomainException
     */
    public function receive(CashSession $session, User $user, ?string $note = null): CashSession
    {
        $this->assertBranch((int) $session->branch_id);

        return DB::transaction(function () use ($session, $user, $note) {
            $session = CashSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($session->status !== CashSession::STATUS_CLOSED) {
                throw new DomainException($session->isOpen()
                    ? 'The cashier has not closed this drawer yet.'
                    : 'This cash is already received.');
            }

            if ((int) $session->user_id === (int) $user->id && !$user->isAdmin()) {
                throw new DomainException('Another person must receive your cash.');
            }

            $session->fill([
                'status' => CashSession::STATUS_RECEIVED,
                'received_by' => $user->id,
                'received_at' => now(),
                'receive_note' => $note ?: null,
            ])->save();

            return $session;
        });
    }

    /**
     * Admin: open a closed (not received) drawer again, e.g. a wrong count.
     *
     * @throws DomainException
     */
    public function reopen(CashSession $session, User $admin): CashSession
    {
        $this->assertBranch((int) $session->branch_id);

        return DB::transaction(function () use ($session, $admin) {
            $session = CashSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($session->status !== CashSession::STATUS_CLOSED) {
                throw new DomainException('Only a closed drawer that is not received yet can be opened again.');
            }

            $other = $this->openSessionOf((int) $session->user_id);
            if ($other && $other->id !== $session->id) {
                throw new DomainException('This cashier has another open drawer. Close it first.');
            }

            ActivityLog::create([
                'branch_id' => $session->branch_id,
                'table_name' => 'cash_sessions',
                'record_id' => $session->id,
                'action' => 'reopened',
                'old_values' => $session->only(['closed_at', 'expected_cash', 'counted_cash', 'difference', 'denominations', 'close_note']),
                'new_values' => ['status' => CashSession::STATUS_OPEN],
                'user_id' => $admin->id,
            ]);

            $session->fill([
                'status' => CashSession::STATUS_OPEN,
                'closed_at' => null,
                'cash_in' => null,
                'cash_out' => null,
                'expected_cash' => null,
                'counted_cash' => null,
                'difference' => null,
                'denominations' => null,
                'lines' => null,
                'reopen_count' => $session->reopen_count + 1,
            ])->save();

            return $session;
        });
    }

    /**
     * A closed drawer whose records were changed after closing (a payment
     * deleted, an expense added late...): the amount now, or null when same.
     */
    public function changedSinceClose(CashSession $session): ?float
    {
        if ($session->isOpen() || $session->expected_cash === null) {
            return null;
        }

        $now = $this->summary($session)['expected'];

        return abs($now - (float) $session->expected_cash) >= 0.01 ? $now : null;
    }

    /**
     * @throws DomainException
     */
    protected function assertBranch(int $branchId): void
    {
        if (!$this->branchAccess->canAccessBranch($branchId)) {
            throw new DomainException('You do not have access to this branch.');
        }
    }
}
