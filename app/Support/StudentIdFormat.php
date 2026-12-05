<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

/**
 * The letters at the start of a new student's ID (Nexora Admin > Student ID,
 * Super Admin). "SA" + grade code + number: SA10001. Each institute sets its
 * own (Savidya "SV" -> SV10001). Only new students get it: the IDs given
 * before (and the cards printed with them) stay as they are.
 *
 * Stored in system_settings (student_id_prefix).
 */
class StudentIdFormat
{
    public const KEY = 'student_id_prefix';

    public const CACHE_KEY = 'nexora.student_id_prefix';

    public const DEFAULT = 'SA';

    /** 1-4 capital letters (A-Z): an ID is also the card QR and the portal username. */
    public const PATTERN = '/^[A-Z]{1,4}$/';

    public static function prefix(): string
    {
        $value = Cache::rememberForever(
            self::CACHE_KEY,
            // '' when not set: a null is not kept by the cache, so every page
            // would write the cache file again (and fail if root made it)
            fn () => SystemSetting::query()->where('key', self::KEY)->value('value') ?? ''
        );

        $value = strtoupper(trim((string) $value));

        return preg_match(self::PATTERN, $value) ? $value : self::DEFAULT;
    }

    public static function save(string $prefix): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => self::KEY],
            ['value' => strtoupper(trim($prefix))]
        );

        Cache::forget(self::CACHE_KEY);
    }

    /** What a new student's ID looks like (sample: grade 10, the first one). */
    public static function example(?string $prefix = null, string $gradeCode = '10'): string
    {
        return ($prefix ?? self::prefix()) . $gradeCode . '001';
    }
}
