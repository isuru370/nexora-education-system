<?php

namespace App\Support;

use App\Models\Student;
use Illuminate\Support\Facades\Cache;

/**
 * Student Display: a second screen (a tablet in landscape) beside the
 * cashier, facing the student. When the cashier scans or pays a student
 * (staff app or web), the student is put on that user's display; the
 * display page (/display) asks every second or two and shows the student.
 *
 * One display per user: the tablet is logged in with the cashier's own
 * account, so two cashiers never see each other's students.
 */
class StudentDisplay
{
    public const SCAN = 'scan';

    public const ATTENDANCE = 'attendance';

    public const PAYMENT = 'payment';

    /** How long a student stays on the display */
    public const SHOW_SECONDS = 30;

    private static function key(int $userId): string
    {
        return 'student_display:' . $userId;
    }

    /** The student a scanned / typed code (permanent ID or temporary QR) belongs to */
    public static function studentIdFor(?string $code): ?int
    {
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }

        $id = Student::query()
            ->where(fn ($q) => $q->where('custom_id', $code)->orWhere('temporary_qr_code', $code))
            ->value('id');

        return $id ? (int) $id : null;
    }

    public static function push(int $userId, int $studentId, string $event, ?string $message = null): void
    {
        $previous = Cache::get(self::key($userId));

        Cache::put(self::key($userId), [
            // a new number every time, so the display knows something changed
            'seq' => (int) ($previous['seq'] ?? 0) + 1,
            'student_id' => $studentId,
            'event' => $event,
            'message' => $message !== null ? mb_substr($message, 0, 120) : null,
            'at' => now()->toIso8601String(),
        ], now()->addHours(12));
    }

    /** @return array{seq:int, student_id:int, event:string, message:?string, at:string}|null */
    public static function latest(int $userId): ?array
    {
        $entry = Cache::get(self::key($userId));

        return is_array($entry) ? $entry : null;
    }
}
