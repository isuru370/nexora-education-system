<?php

namespace App\Support;

use App\Models\PaymentSplitSnapshot;
use App\Models\SystemSetting;
use App\Models\TeacherPayment;
use App\Models\TeacherSalary;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Salary day" (Teacher Salaries page, Admin, one for the whole institute).
 *
 * Some institutes pay the salary of a month on a day of the next month
 * (e.g. the 10th). With salary day D:
 *  - a class fee FOR month M paid up to day D of M+1 counts to M's salary
 *    (December fee paid 08 Jan -> December salary)
 *  - paid after day D it goes to the salary of the time it was paid
 *    (December fee paid 12 Jan -> January salary)
 *  - a fee paid early for a later month goes to that month's salary
 *    (January fee paid 20 Dec -> January salary)
 *  - an advance / deduction given up to day D goes to the previous month,
 *    only while that month's salary is not paid yet
 *
 * Off (0) = by the date the money came in, as before. The rule starts from a
 * month ("from") that has no paid salary yet, so paid salaries never change.
 *
 * The salary month of each fee / advance is kept on its row (salary_month),
 * set when it is saved. Stored in system_settings (salary_day, salary_day_from).
 */
class SalaryDay
{
    public const CACHE_KEY = 'nexora.salary_day';

    public const KEYS = [
        'day' => 'salary_day',
        'from' => 'salary_day_from',
    ];

    public const MAX_DAY = 28;

    /** @return array{enabled: bool, day: int, from: ?string} */
    public static function rule(): array
    {
        $values = Cache::rememberForever(self::CACHE_KEY, fn () => SystemSetting::query()
            ->whereIn('key', array_values(self::KEYS))
            ->pluck('value', 'key')
            ->all());

        $day = (int) ($values[self::KEYS['day']] ?? 0);
        $day = ($day >= 1 && $day <= self::MAX_DAY) ? $day : 0;
        $from = $values[self::KEYS['from']] ?? null;
        $from = (is_string($from) && preg_match('/^\d{4}-\d{2}$/', $from)) ? $from : null;

        return [
            'enabled' => $day > 0 && $from !== null,
            'day' => $day,
            'from' => $from,
        ];
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Does the rule apply to the salary of this month? */
    public static function appliesTo(int $year, int $month): bool
    {
        $rule = self::rule();

        return $rule['enabled'] && sprintf('%04d-%02d', $year, $month) >= $rule['from'];
    }

    /**
     * Last moment a fee for this month still counts to its salary
     * (end of salary day of the next month), or null without the rule.
     */
    public static function cutoff(int $year, int $month): ?Carbon
    {
        if (!self::appliesTo($year, $month)) {
            return null;
        }

        return Carbon::create($year, $month, 1)->addMonthNoOverflow()->day(self::rule()['day'])->endOfDay();
    }

    /**
     * Salary month (first day) of a class fee paid at $paidAt for $feeMonth.
     */
    public static function salaryMonthForFee(CarbonInterface $paidAt, ?CarbonInterface $feeMonth): Carbon
    {
        $month = Carbon::parse($paidAt)->startOfMonth()->startOfDay();
        $rule = self::rule();

        if (!$rule['enabled']) {
            return $month;
        }

        if ($paidAt->day <= $rule['day']) {
            $previous = $month->copy()->subMonthNoOverflow();
            if ($previous->format('Y-m') >= $rule['from']) {
                $month = $previous;
            }
        }

        if ($feeMonth) {
            $fee = Carbon::parse($feeMonth)->startOfMonth()->startOfDay();
            if ($fee->greaterThan($month) && $fee->format('Y-m') >= $rule['from']) {
                $month = $fee;
            }
        }

        return $month;
    }

    /**
     * Salary month (first day) of an advance / deduction given on $date.
     */
    public static function salaryMonthForTeacherPayment(CarbonInterface $date, int $teacherId, int $branchId): Carbon
    {
        $month = Carbon::parse($date)->startOfMonth()->startOfDay();
        $rule = self::rule();

        if (!$rule['enabled'] || $date->day > $rule['day']) {
            return $month;
        }

        $previous = $month->copy()->subMonthNoOverflow();

        if ($previous->format('Y-m') < $rule['from']) {
            return $month;
        }

        $previousPaid = TeacherSalary::query()
            ->where('branch_id', $branchId)
            ->where('teacher_id', $teacherId)
            ->where('salary_year', $previous->year)
            ->where('salary_month', $previous->month)
            ->where('status', 'paid')
            ->exists();

        return $previousPaid ? $month : $previous;
    }

    /**
     * Month the salary pages open on: in the first days of a month (up to the
     * salary day) the previous month, whose salary is paid now.
     *
     * @return array{0: int, 1: int}
     */
    public static function defaultMonth(): array
    {
        $now = now();
        $rule = self::rule();

        if ($rule['enabled'] && $now->day <= $rule['day']) {
            $previous = $now->copy()->startOfMonth()->subMonthNoOverflow();
            if ($previous->format('Y-m') >= $rule['from']) {
                return [$previous->year, $previous->month];
            }
        }

        return [$now->year, $now->month];
    }

    /**
     * First month the rule can start from: the month after the last paid
     * salary (any branch), and not before last month.
     */
    public static function earliestFrom(): string
    {
        $lastPaid = TeacherSalary::query()
            ->where('status', 'paid')
            ->selectRaw('MAX(salary_year * 100 + salary_month) as last_key')
            ->value('last_key');

        $earliest = now()->startOfMonth()->subMonthNoOverflow();

        if ($lastPaid) {
            $afterPaid = Carbon::create(intdiv((int) $lastPaid, 100), (int) $lastPaid % 100, 1)->addMonthNoOverflow();
            if ($afterPaid->greaterThan($earliest)) {
                $earliest = $afterPaid;
            }
        }

        return $earliest->format('Y-m');
    }

    /**
     * Save the rule and put the fees / advances of the months from $from
     * (none of them paid) into their salary month again.
     *
     * @return array{fees: int, teacher_payments: int}  rows moved
     *
     * @throws DomainException
     */
    public static function save(int $day, ?string $from): array
    {
        if ($day < 0 || $day > self::MAX_DAY) {
            throw new DomainException('Salary day must be between 1 and ' . self::MAX_DAY . ' (0 = off).');
        }

        $earliest = self::earliestFrom();
        $from = $from ?: $earliest;

        if (!preg_match('/^\d{4}-\d{2}$/', $from)) {
            throw new DomainException('Choose the month the salary day starts from.');
        }

        if ($from < $earliest) {
            throw new DomainException('Salaries are already paid up to ' . Carbon::parse($earliest . '-01')->subMonthNoOverflow()->format('F Y')
                . '. The salary day can start from ' . Carbon::parse($earliest . '-01')->format('F Y') . ' or later.');
        }

        return DB::transaction(function () use ($day, $from) {
            SystemSetting::query()->updateOrCreate(['key' => self::KEYS['day']], ['value' => (string) $day]);
            SystemSetting::query()->updateOrCreate(['key' => self::KEYS['from']], ['value' => $from]);
            self::forget();

            return self::reassign($from);
        });
    }

    /**
     * Put the rows of months from $from (not paid) into their salary month
     * by the current rule. Rows already in an earlier month stay there.
     *
     * @return array{fees: int, teacher_payments: int}
     */
    public static function reassign(string $from): array
    {
        $fromDate = Carbon::parse($from . '-01')->startOfDay();
        $moved = ['fees' => 0, 'teacher_payments' => 0];

        PaymentSplitSnapshot::query()
            ->with(['payment' => fn ($query) => $query->withTrashed()->select('id', 'payment_month')])
            ->where(fn ($query) => $query->where('salary_month', '>=', $fromDate->toDateString())
                ->orWhere('payment_date', '>=', $fromDate))
            ->whereNull('carried_to_salary_id')
            ->chunkById(500, function ($snapshots) use ($fromDate, &$moved) {
                foreach ($snapshots as $snapshot) {
                    if ($snapshot->salary_month && Carbon::parse($snapshot->salary_month)->lessThan($fromDate)) {
                        continue;
                    }

                    $month = self::salaryMonthForFee($snapshot->payment_date, optional($snapshot->payment)->payment_month);
                    $month = $month->lessThan($fromDate) ? $fromDate->copy() : $month;

                    if (optional($snapshot->salary_month)->toDateString() !== $month->toDateString()) {
                        $snapshot->forceFill(['salary_month' => $month->toDateString()])->saveQuietly();
                        $moved['fees']++;
                    }
                }
            });

        TeacherPayment::query()
            ->where(fn ($query) => $query->where('salary_month', '>=', $fromDate->toDateString())
                ->orWhere('payment_date', '>=', $fromDate->toDateString()))
            ->chunkById(500, function ($payments) use ($fromDate, &$moved) {
                foreach ($payments as $payment) {
                    if ($payment->salary_month && Carbon::parse($payment->salary_month)->lessThan($fromDate)) {
                        continue;
                    }

                    $month = self::salaryMonthForTeacherPayment($payment->payment_date, (int) $payment->teacher_id, (int) $payment->branch_id);
                    $month = $month->lessThan($fromDate) ? $fromDate->copy() : $month;

                    if (optional($payment->salary_month)->toDateString() !== $month->toDateString()) {
                        $payment->forceFill(['salary_month' => $month->toDateString()])->saveQuietly();
                        $moved['teacher_payments']++;
                    }
                }
            });

        return $moved;
    }
}
