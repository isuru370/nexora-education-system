<?php

namespace App\Services\Lms;

use App\Support\Features;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Online money (NexoraLMS) for one month, read from this institute's LMS:
 *
 *   GET {NEXORA_LMS_URL}/api/nexora/month?month=YYYY-MM   (X-Lms-Key: NEXORA_LMS_KEY)
 *
 * Nothing is stored here: the LMS keeps the money, so a voided receipt
 * there is gone here too. Answers are cached for 5 minutes (a failure for
 * 1 minute) so pages stay fast. Never added to physical income or salaries.
 */
class LmsMoney
{
    public const CACHE_SECONDS = 300;

    public function available(): bool
    {
        return Features::enabled('lms') && $this->url() !== '' && $this->key() !== '';
    }

    /**
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    public function month(string $month, bool $fresh = false): array
    {
        if (! $this->available()) {
            return ['ok' => false, 'error' => 'The LMS is not connected. Set NEXORA_LMS_URL and NEXORA_LMS_KEY.'];
        }

        $cacheKey = 'lms.money.' . $month;

        if ($fresh) {
            Cache::forget($cacheKey);
        }

        if (($hit = Cache::get($cacheKey)) !== null) {
            return $hit;
        }

        $result = $this->fetch($month);
        Cache::put($cacheKey, $result, $result['ok'] ? self::CACHE_SECONDS : 60);

        return $result;
    }

    /**
     * Several months added together (for a date range on the income page).
     * Null when any month could not be read.
     *
     * @param  list<string>  $months
     * @return array{teacher_shares: float, institute_income: float, total_expenses: float, profit: float, total_income: float}|null
     */
    public function total(array $months): ?array
    {
        $sum = ['total_income' => 0.0, 'teacher_shares' => 0.0, 'institute_income' => 0.0, 'total_expenses' => 0.0, 'profit' => 0.0];

        foreach ($months as $month) {
            $r = $this->month($month);

            if (! $r['ok']) {
                return null;
            }

            foreach ($sum as $k => $v) {
                $sum[$k] = round($v + (float) ($r['data'][$k] ?? 0), 2);
            }
        }

        return $sum;
    }

    /**
     * The months a date range touches, oldest first (at most 12).
     *
     * @return list<string>
     */
    public static function monthsBetween(Carbon $from, Carbon $to): array
    {
        $months = [];

        for ($m = $from->copy()->startOfMonth(); $m->lte($to) && count($months) < 12; $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }

        return $months;
    }

    /**
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    private function fetch(string $month): array
    {
        try {
            $res = Http::acceptJson()
                ->withHeaders(['X-Lms-Key' => $this->key()])
                ->connectTimeout(3)
                ->timeout(6)
                ->get($this->url() . '/api/nexora/month', ['month' => $month]);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'Could not reach the LMS. Check that it is online and NEXORA_LMS_URL is right.'];
        }

        if ($res->status() === 404) {
            return ['ok' => false, 'error' => 'The LMS did not accept the key. In the LMS, Settings → Teachers → Nexora must have the same key as NEXORA_LMS_KEY.'];
        }

        if (! $res->ok() || ! is_array($res->json()) || ! array_key_exists('total_income', $res->json())) {
            return ['ok' => false, 'error' => 'The LMS gave an unexpected answer (HTTP ' . $res->status() . ').'];
        }

        return ['ok' => true, 'data' => $res->json()];
    }

    private function url(): string
    {
        return rtrim((string) config('services.nexora.lms_url'), '/');
    }

    private function key(): string
    {
        return (string) config('services.nexora.lms_key');
    }
}
