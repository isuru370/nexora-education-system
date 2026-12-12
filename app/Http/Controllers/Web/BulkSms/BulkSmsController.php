<?php

namespace App\Http\Controllers\Web\BulkSms;

use App\Http\Controllers\Controller;
use App\Jobs\SendBulkSmsPart;
use App\Models\BulkSms;
use App\Models\Grade;
use App\Models\Teacher;
use App\Services\SmsService;
use App\Services\Web\BulkSms\BulkSmsAudience;
use App\Support\SmsText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Administration > Bulk SMS (feature bulk_sms, Admin only): one message to
 * the guardians of all / some students, with the number of SMS and the cost.
 */
class BulkSmsController extends Controller
{
    public const MAX_LENGTH = 1000;

    public const PART_SIZE = 100;

    public function index()
    {
        return view('bulk-sms.index', [
            'grades' => Grade::query()->where('is_active', true)->orderBy('grade_name')->get(['id', 'grade_name']),
            'teachers' => Teacher::query()->orderBy('full_name')->get(['id', 'full_name']),
            'price' => self::price(),
            'history' => BulkSms::query()->with('user:id,name')->latest('id')->limit(30)->get(),
            'configured' => (new SmsService())->isConfigured(),
        ]);
    }

    /** Counts and cost for the chosen students and message (no SMS sent) */
    public function preview(Request $request, BulkSmsAudience $audience): JsonResponse
    {
        $filters = $this->filters($request);
        $who = $audience->resolve($filters);
        $text = SmsText::measure((string) $request->input('message', ''));

        return response()->json($this->summary($who, $text));
    }

    public function balance(): JsonResponse
    {
        $sms = new SmsService();
        if (!$sms->isConfigured()) {
            return response()->json(['ok' => false, 'error' => 'SMS account is not set (SMS_* settings).']);
        }

        $result = $sms->getBalance();
        $balance = $result['current_balance'] ?? null;

        return response()->json([
            'ok' => (bool) ($result['success'] ?? false) || $balance !== null,
            'balance' => is_numeric($balance) ? (float) $balance : $balance,
            'error' => $result['error'] ?? null,
        ]);
    }

    public function test(Request $request): JsonResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:20'],
            'message' => ['required', 'string', 'max:' . self::MAX_LENGTH],
        ]);

        if (SmsService::mobile($data['number']) === '') {
            return response()->json(['ok' => false, 'error' => 'Enter a mobile number like 07XXXXXXXX.'], 422);
        }

        $result = (new SmsService())->sendSms($data['number'], $data['message'], true);

        return response()->json([
            'ok' => (bool) ($result['success'] ?? false),
            'error' => ($result['success'] ?? false) ? null : ($result['error'] ?? 'SMS provider error'),
        ]);
    }

    public function send(Request $request, BulkSmsAudience $audience)
    {
        $filters = $this->filters($request);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:' . self::MAX_LENGTH],
            'expected_recipients' => ['required', 'integer', 'min:1'],
        ]);

        if (!(new SmsService())->isConfigured()) {
            return back()->withInput()->with('error', 'The SMS account is not set (SMS_USER_ID, SMS_API_KEY, SMS_SENDER_ID).');
        }

        $message = SmsText::clean($data['message']);
        $text = SmsText::measure($message);
        $who = $audience->resolve($filters);

        if ($who['recipients'] === 0) {
            return back()->withInput()->with('error', 'No guardian numbers for these students.');
        }

        // the counts changed after the admin checked them (a new student ...)
        if ($who['recipients'] !== (int) $data['expected_recipients']) {
            return back()->withInput()->with('error', "The number of parents changed ({$who['recipients']} now). Check the summary and send again.");
        }

        $summary = $this->summary($who, $text);

        $row = BulkSms::create([
            'user_id' => auth()->id(),
            'message' => $message,
            'audience' => $filters,
            'audience_label' => $who['label'],
            'students' => $who['students'],
            'recipients' => $who['recipients'],
            'is_unicode' => $text['unicode'],
            'parts' => $text['parts'],
            'sms_count' => $summary['sms_count'],
            'price' => self::price(),
            'cost' => $summary['cost'],
            'status' => BulkSms::SENDING,
        ]);

        foreach (array_chunk($who['numbers'], self::PART_SIZE) as $numbers) {
            SendBulkSmsPart::dispatch($row->id, $numbers);
        }

        Log::info('Bulk SMS sent', ['id' => $row->id, 'user_id' => auth()->id(), 'recipients' => $row->recipients, 'sms' => $row->sms_count]);

        return redirect()->route('bulk-sms.index')->with('success',
            "Sending to {$row->recipients} parents: {$row->sms_count} SMS, Rs. " . number_format((float) $row->cost, 2) . '.');
    }

    /** Status of the last messages (the history list updates itself) */
    public function history(): JsonResponse
    {
        return response()->json(BulkSms::query()->latest('id')->limit(30)->get(['id', 'status', 'sent', 'failed', 'recipients', 'last_error']));
    }

    public static function price(): float
    {
        return round((float) config('services.sms.price', 0.70), 2);
    }

    private function filters(Request $request): array
    {
        $request->validate([
            'who' => ['nullable', Rule::in(BulkSmsAudience::WHO)],
            'status' => ['nullable', Rule::in(BulkSmsAudience::STATUS)],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
        ]);

        $who = $request->input('who', 'all');

        return [
            'who' => $who,
            'status' => $request->input('status', 'active'),
            'ids' => $who === 'all' ? [] : array_values(array_map('intval', (array) $request->input('ids', []))),
        ];
    }

    private function summary(array $who, array $text): array
    {
        $smsCount = $who['recipients'] * $text['parts'];

        return [
            'students' => $who['students'],
            'recipients' => $who['recipients'],
            'no_number' => $who['no_number'],
            'same_number' => $who['same_number'],
            'unicode' => $text['unicode'],
            'length' => $text['length'],
            'per_sms' => $text['per_sms'],
            'parts' => $text['parts'],
            'sms_count' => $smsCount,
            'price' => self::price(),
            'cost' => round($smsCount * self::price(), 2),
        ];
    }
}
