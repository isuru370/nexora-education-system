<?php

namespace App\Jobs;

use App\Models\BulkSms;
use App\Services\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Bulk SMS: one part (at most 100 numbers, one API call).
 * Tried once only: a retry could send (and charge) the same SMS twice.
 */
class SendBulkSmsPart implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    /** @param array<int, string> $numbers */
    public function __construct(public int $bulkSmsId, public array $numbers)
    {
        $this->onQueue('sms');
    }

    public function handle(SmsService $sms): void
    {
        $row = BulkSms::query()->find($this->bulkSmsId);
        if (!$row) {
            return;
        }

        $count = count($this->numbers);

        try {
            $result = $sms->sendBulkSms($this->numbers, $row->message, true);
        } catch (Throwable $e) {
            $result = ['success' => false, 'error' => $e->getMessage()];
        }

        if ($result['success'] ?? false) {
            BulkSms::recordPart($this->bulkSmsId, $count, 0);
        } else {
            BulkSms::recordPart($this->bulkSmsId, 0, $count, (string) ($result['error'] ?? 'SMS provider error'));
        }
    }

    public function failed(Throwable $e): void
    {
        BulkSms::recordPart($this->bulkSmsId, 0, count($this->numbers), $e->getMessage());
    }
}
