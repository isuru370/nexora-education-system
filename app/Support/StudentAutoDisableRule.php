<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Auto-disable students (Students > Auto-disabled Students, Admin):
 * every night a student with no attendance for N months is made inactive
 * and taken out of their classes (disable:expired-students).
 * On by default, 2 months.
 */
class StudentAutoDisableRule
{
    public const ON_KEY = 'student_auto_disable';

    public const MONTHS_KEY = 'student_auto_disable_months';

    public const CACHE_KEY = 'nexora.student_auto_disable';

    public const DEFAULT_MONTHS = 2;

    public const MONTHS = [1, 2, 3, 4, 5, 6];

    /** @return array{on: bool, months: int} */
    public static function get(): array
    {
        $values = Cache::rememberForever(
            self::CACHE_KEY,
            // '' when not set: a null is not kept by the cache
            fn () => SystemSetting::query()->whereIn('key', [self::ON_KEY, self::MONTHS_KEY])->pluck('value', 'key')->all() ?: ''
        );
        $values = is_array($values) ? $values : [];

        $months = (int) ($values[self::MONTHS_KEY] ?? self::DEFAULT_MONTHS);

        return [
            'on' => ($values[self::ON_KEY] ?? '1') !== '0',
            'months' => in_array($months, self::MONTHS, true) ? $months : self::DEFAULT_MONTHS,
        ];
    }

    public static function enabled(): bool
    {
        return self::get()['on'];
    }

    public static function months(): int
    {
        return self::get()['months'];
    }

    public static function save(bool $on, int $months): void
    {
        SystemSetting::query()->updateOrCreate(['key' => self::ON_KEY], ['value' => $on ? '1' : '0']);
        SystemSetting::query()->updateOrCreate(
            ['key' => self::MONTHS_KEY],
            ['value' => (string) (in_array($months, self::MONTHS, true) ? $months : self::DEFAULT_MONTHS)]
        );
        Cache::forget(self::CACHE_KEY);
    }

    public static function label(): string
    {
        $months = self::months();

        return $months === 1 ? '1 month' : "{$months} months";
    }
}
