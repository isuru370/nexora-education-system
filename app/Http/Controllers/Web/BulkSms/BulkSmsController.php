<?php

namespace App\Http\Controllers\Web\BulkSms;

use App\Http\Controllers\Controller;
use App\Jobs\SendBulkSmsPart;
use App\Models\BulkSms;
use App\Models\Grade;
use App\Models\Teacher;
use App\Services\SmsService;
use App\Services\Web\BulkSms\BulkSmsAudience;
use App\Services\Web\BulkSms\BulkSmsFileNumbers;
use App\Support\SmsText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use RuntimeException;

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
    public function preview(Request $request, BulkSmsAudience $audience, BulkSmsFileNumbers $files): JsonResponse
    {
        try {
            $who = $this->audience($request, $audience, $files);
        } catch (RuntimeException $e) {
            return response()->json(['file_error' => $e->getMessage()], 422);
        }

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

    public function send(Request $request, BulkSmsAudience $audience, BulkSmsFileNumbers $files)
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:' . self::MAX_LENGTH],
            'expected_recipients' => ['required', 'integer', 'min:1'],
        ]);

        if (!(new SmsService())->isConfigured()) {
            return back()->withInput()->with('error', 'The SMS account is not set (SMS_USER_ID, SMS_API_KEY, SMS_SENDER_ID).');
        }

        $message = SmsText::clean($data['message']);
        $text = SmsText::measure($message);

        try {
            $who = $this->audience($request, $audience, $files);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($who['recipients'] === 0) {
            return back()->withInput()->with('error', 'No numbers to send to (choose students and / or a file).');
        }

        // the counts changed after the admin checked them (a new student ...)
        if ($who['recipients'] !== (int) $data['expected_recipients']) {
            return back()->withInput()->with('error', "The number of people changed ({$who['recipients']} now). Check the summary and send again.");
        }

        $summary = $this->summary($who, $text);

        $row = BulkSms::create([
            'user_id' => auth()->id(),
            'message' => $message,
            'audience' => $who['audience'],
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
            "Sending to {$row->recipients} numbers: {$row->sms_count} SMS, Rs. " . number_format((float) $row->cost, 2) . '.');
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

    /**
     * Who gets the SMS: system students (their guardian numbers) and / or
     * an uploaded Excel / CSV file (people not in the system). One SMS per
     * number. The file and its numbers are not kept.
     */
    private function audience(Request $request, BulkSmsAudience $audience, BulkSmsFileNumbers $files): array
    {
        $request->validate([
            'use_students' => ['nullable', 'boolean'],
            'use_file' => ['nullable', 'boolean'],
            'numbers_file' => ['nullable', 'file', 'mimes:xlsx,xls,csv,txt', 'max:4096'],
        ]);

        $useStudents = $request->boolean('use_students', true);
        $useFile = $request->boolean('use_file');
        $filters = $this->filters($request);

        $students = $useStudents
            ? $audience->resolve($filters)
            : ['students' => 0, 'numbers' => [], 'recipients' => 0, 'no_number' => 0, 'same_number' => 0, 'label' => null];

        $file = null;
        if ($useFile) {
            if (!$request->hasFile('numbers_file')) {
                throw new RuntimeException('Choose the Excel / CSV file.');
            }
            $file = $files->read($request->file('numbers_file'));
        }

        $studentNumbers = array_fill_keys($students['numbers'], true);
        $fileNumbers = $file ? array_fill_keys($file['numbers'], true) : [];
        $all = $studentNumbers + $fileNumbers;

        $labels = array_filter([
            $students['label'],
            $file ? $file['name'] . ' (' . $file['unique'] . ')' : null,
        ]);

        return [
            'students' => $students['students'],
            'no_number' => $students['no_number'],
            'same_number' => $students['same_number'],
            'student_numbers' => $students['recipients'],
            'file' => $file ? array_diff_key($file, ['numbers' => true]) : null,
            'in_both' => count(array_intersect_key($studentNumbers, $fileNumbers)),
            'numbers' => array_map('strval', array_keys($all)),
            'recipients' => count($all),
            'label' => mb_substr(implode(' + ', $labels), 0, 255),
            'audience' => [
                'students' => $useStudents ? $filters : null,
                'file' => $file ? ['name' => $file['name'], 'numbers' => $file['unique']] : null,
            ],
        ];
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
            'student_numbers' => $who['student_numbers'],
            'file' => $who['file'],
            'in_both' => $who['in_both'],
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
