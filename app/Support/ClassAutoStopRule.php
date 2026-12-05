<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Stop a class after this many class days in a row were cancelled
 * (Academic > Stopped Classes, Admin). 0 = off. Default 8.
 */
class ClassAutoStopRule
{
    public const KEY = 'class_auto_stop_days';

    public const CACHE_KEY = 'nexora.class_auto_stop_days';

    public const DEFAULT = 8;

    public const MAX = 52;

    public static function days(): int
    {
        $value = Cache::rememberForever(
            self::CACHE_KEY,
            // '' when not set: a null is not kept by the cache, so every page
            // would write the cache file again (and fail if root made it)
            fn () => SystemSetting::query()->where('key', self::KEY)->value('value') ?? ''
        );

        if ($value === null || $value === '') {
            return self::DEFAULT;
        }

        return max(0, min(self::MAX, (int) $value));
    }

    public static function save(int $days): void
    {
        SystemSetting::query()->updateOrCreate(['key' => self::KEY], ['value' => (string) max(0, min(self::MAX, $days))]);
        Cache::forget(self::CACHE_KEY);
    }
}
