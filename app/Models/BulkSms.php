<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** One Bulk SMS message (feature bulk_sms). The numbers are not kept. */
class BulkSms extends Model
{
    public const SENDING = 'sending';
    public const SENT = 'sent';
    public const PARTIAL = 'partial';
    public const FAILED = 'failed';

    protected $table = 'bulk_sms';

    protected $fillable = [
        'user_id', 'message', 'audience', 'audience_label', 'students', 'recipients',
        'is_unicode', 'parts', 'sms_count', 'price', 'cost', 'status', 'sent', 'failed',
        'last_error', 'finished_at',
    ];

    protected $casts = [
        'audience' => 'array',
        'is_unicode' => 'boolean',
        'price' => 'decimal:2',
        'cost' => 'decimal:2',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A part (chunk of numbers) finished: count it, and close the message when all are done */
    public static function recordPart(int $id, int $sent, int $failed, ?string $error = null): void
    {
        DB::transaction(function () use ($id, $sent, $failed, $error) {
            $row = self::query()->lockForUpdate()->find($id);
            if (!$row) {
                return;
            }

            $row->sent += $sent;
            $row->failed += $failed;
            if ($error) {
                $row->last_error = mb_substr($error, 0, 500);
            }

            if ($row->sent + $row->failed >= $row->recipients) {
                $row->status = $row->failed === 0 ? self::SENT : ($row->sent === 0 ? self::FAILED : self::PARTIAL);
                $row->finished_at = now();
            }

            $row->save();
        });
    }
}
