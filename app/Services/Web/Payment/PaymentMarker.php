<?php

namespace App\Services\Web\Payment;

use App\Models\ClassCategoryFeeOption;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentClassEnrollment;
use App\Services\Web\Receipt\ReceiptNumberService;
use App\Support\HallFee;
use App\Support\PerDayFee;
use App\Support\PaymentRules;
use App\Support\PromotedEnrollments;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

class PaymentMarker
{
    public function __construct(
        protected PaymentSplitSnapshotService $splitSnapshotService,
        protected ReceiptNumberService $receiptNumberService,
    ) {}

    private const ALLOWED_MARK_METHODS = [
        'qr_mobile', 'qr_web', 'manual_mobile', 'manual_web',
    ];

    private const ALLOWED_PAYMENT_METHODS = [
        'cash', 'card', 'bank_transfer', 'online', 'cheque', 'other',
    ];

    /**
     * Create one completed payment.
     */
    public function mark(
        Student $student,
        StudentClassEnrollment $enrollment,
        array $data
    ): Payment {
        // 1. Verify enrollment belongs to student
        if ((int) $enrollment->student_id !== (int) $student->id) {
            throw new \RuntimeException(
                'The selected class enrollment does not belong to this student.'
            );
        }

        // 2. Branch ID — from enrollment (never trust user input)
        $branchId = (int) $enrollment->branch_id;

        // 3. Mark method
        $markMethod = $data['mark_method'] ?? null;
        if (!in_array($markMethod, self::ALLOWED_MARK_METHODS, true)) {
            throw new \InvalidArgumentException('Invalid payment mark method.');
        }

        // 4. Payment method
        $paymentMethod = $data['payment_method'] ?? 'cash';
        if (!in_array($paymentMethod, self::ALLOWED_PAYMENT_METHODS, true)) {
            throw new \InvalidArgumentException('Invalid payment method.');
        }

        // 5. Payment month
        if (!isset($data['payment_month']) || trim((string) $data['payment_month']) === '') {
            throw new \InvalidArgumentException('Payment month is required.');
        }

        try {
            $paymentMonth = Carbon::parse($data['payment_month'])->startOfMonth();
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('Invalid payment month.');
        }

        // 5a. A promoted class's old place: only the months before the
        //     promotion (any old month); the start month and later belong to
        //     the new class
        if (!$enrollment->is_active) {
            $before = PromotedEnrollments::payableBefore($enrollment);
            if (!$before) {
                throw new \InvalidArgumentException('This class enrollment is not active.');
            }
            if ($paymentMonth->gte($before)) {
                throw new \InvalidArgumentException(
                    'This class was promoted from ' . $before->format('M Y') . '. Pay months before '
                    . $before->format('M Y') . ' here; ' . $before->format('M Y') . ' and later go to the new class.'
                );
            }
        }

        // 5b. Per class day (Payment Rules + the class's payment type): the
        //     class day this payment is for - in this month, to pay, not paid
        $perDay = PerDayFee::isPerDay($enrollment);
        $scheduleId = null;
        if ($perDay) {
            $day = PerDayFee::payableDays($enrollment, $paymentMonth, array_filter([(int) ($data['class_schedule_id'] ?? 0)]))[0];
            $scheduleId = $day['schedule_id'];
            $data['note'] = trim(($data['note'] ?? '') . ' [Class day ' . $day['label'] . ']');
        }

        // 6. Amount
        $amount = isset($data['amount']) ? (float) $data['amount'] : 0;
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Payment amount must be greater than zero.');
        }

        // 7. Discount
        $discountAmount = isset($data['discount_amount']) ? (float) $data['discount_amount'] : 0;
        if ($discountAmount < 0) {
            throw new \InvalidArgumentException('Discount amount cannot be negative.');
        }

        // 8-10. Gross fee (class fee + hall fee)
        $grossFee = $this->grossFee($enrollment);

        // Multi-class discount: set by PaymentService::bulkPay (never by the
        // cashier), off the class fee only
        // (not for a class paid per day)
        $multiClassDiscount = $perDay ? 0.0 : round(min(
            max((float) ($data['multi_class_discount'] ?? 0), 0),
            max((float) $enrollment->final_fee, 0)
        ), 2);
        if ($multiClassDiscount > 0) {
            $discountAmount += $multiClassDiscount;
            $data['note'] = trim(($data['note'] ?? '') . ' [Multi-class discount Rs. '
                . number_format($multiClassDiscount, 2) . ']');
        }

        // 11. Discount validation
        if ($discountAmount > $grossFee) {
            throw new \InvalidArgumentException(sprintf(
                'Discount amount cannot exceed the total fee of Rs. %.2f.',
                $grossFee
            ));
        }

        // 12. Payable
        $payableAmount = round(max($grossFee - $discountAmount, 0), 2);

        // Payment Rules > fee option: the option the cashier picked for this month
        $option = $this->chosenFeeOption($enrollment, $data['fee_option_id'] ?? null);
        $optionFee = $option ? round((float) $option->fee + $this->hallFee($enrollment), 2) : null;

        // No upper limit: more than the fee is saved as it is (the cashiers
        // check the day's payments and delete a wrong one).

        // 13. Payment amount validation
        //     Payment Rules (per institute, off by default) may allow less:
        //     - fee option: the cashier picked another fee option of the
        //       class category for this month (e.g. Half)
        //     - custom amount: any amount
        //     The part not paid is saved as a discount, so the month is paid.
        if ($amount < $payableAmount) {
            $minimum = $payableAmount;
            $reason = null;

            if ($option && $optionFee < $minimum) {
                $minimum = $optionFee;
                $reason = 'Fee option: ' . $option->label;
            }

            if (PaymentRules::customAmount()) {
                $minimum = 0;
                $reason = $reason ?? 'Custom amount';
            }

            if ($amount < $minimum || $reason === null) {
                throw new \InvalidArgumentException(sprintf(
                    'Payment amount must be at least Rs. %.2f.',
                    $minimum < $payableAmount ? $minimum : $payableAmount
                ));
            }

            $discountAmount = round($grossFee - $amount, 2);
            $data['note'] = trim(($data['note'] ?? '') . ' [' . $reason . ': discount Rs. '
                . number_format($discountAmount, 2) . ']');
        }

        // 14. Duplicate check: this enrollment, or another enrollment of the same
        //     student in the same class + category (a fee option change makes a
        //     new enrollment row, the month paid on the old one is still paid)
        $alreadyPaid = Payment::query()
            ->whereIn('student_class_enrollment_id', StudentClassEnrollment::withTrashed()
                ->where('student_id', $enrollment->student_id)
                ->where('student_class_id', $enrollment->student_class_id)
                ->where('class_category_fee_id', $enrollment->class_category_fee_id)
                ->select('id'))
            ->whereDate('payment_month', $paymentMonth)
            ->where('status', 'completed')
            // a class paid per day: each day is checked above (5b)
            ->when($perDay, fn ($query) => $query->whereRaw('1 = 0'), fn ($query) => $query->whereNull('class_schedule_id'))
            ->exists();

        if ($alreadyPaid) {
            throw new \RuntimeException(
                'Payment already completed for this class and month.'
            );
        }

        // 15. Paid at
        $paidAt = $data['paid_at'] ?? now();
        if (!$paidAt instanceof Carbon) {
            try {
                $paidAt = Carbon::parse($paidAt);
            } catch (\Throwable $e) {
                throw new \InvalidArgumentException('Invalid payment date/time.');
            }
        }

        // 16. Receipt number: always the next REC number. Offline staff app:
        //     the number printed on the phone's receipt (e.g. OF-A3F2-0007)
        //     is kept as the offline receipt, so it can be found later.
        $offlineReceipt = isset($data['receipt_number']) ? mb_substr(trim((string) $data['receipt_number']), 0, 50) : '';
        $receiptNumber = $this->receiptNumberService->generate();

        // 17. Create payment
        try {
            $payment = Payment::create([
                'branch_id' => $branchId,   // ✅ Branch ID
                'student_id' => $student->id,
                'student_class_enrollment_id' => $enrollment->id,
                'user_id' => auth()->id(),
                'mark_method' => $markMethod,
                'amount' => round($amount, 2),
                'discount_amount' => round($discountAmount, 2),
                'multi_class_discount' => $multiClassDiscount,
                'paid_at' => $paidAt,
                'payment_month' => $paymentMonth,
                'class_schedule_id' => $scheduleId,
                'payment_slot' => $scheduleId ?? 0,
                'payment_method' => $paymentMethod,
                'status' => 'completed',
                'receipt_number' => $receiptNumber,
                'offline_receipt_number' => $offlineReceipt !== '' ? $offlineReceipt : null,
                'reference_number' => $data['reference_number'] ?? null,
                'local_uuid' => $data['local_uuid'] ?? null,
                'is_synced' => true,
                'note' => $data['note'] ?? null,
            ]);

            // ✅ Create split snapshot
            $this->splitSnapshotService->createForPayment($payment);

            return $payment;
        } catch (QueryException $e) {
            $message = strtolower($e->getMessage());

            if (strpos($message, 'unique_enrollment_month_payment') !== false) {
                throw new \RuntimeException(
                    'Payment already completed for this class and month.'
                );
            }

            throw $e;
        }
    }

    /**
     * Class fee (selected fee option, 0 for a free card) + hall fee of the
     * active schedule pattern.
     */
    public function grossFee(StudentClassEnrollment $enrollment): float
    {
        $classFee = (float) $enrollment->final_fee;
        if ($classFee < 0) {
            throw new \InvalidArgumentException('Invalid enrollment fee.');
        }

        return round($classFee + $this->hallFee($enrollment), 2);
    }

    public function hallFee(StudentClassEnrollment $enrollment): float
    {
        // highest hall price of the class's active schedule patterns
        $hallFee = HallFee::forEnrollment($enrollment);

        if ($hallFee < 0) {
            throw new \InvalidArgumentException('Invalid hall fee.');
        }

        return round($hallFee, 2);
    }

    /**
     * The fee option the cashier picked for this payment (Payment Rules >
     * fee option). Only an active option of the student's own class category.
     */
    public function chosenFeeOption(StudentClassEnrollment $enrollment, $optionId): ?ClassCategoryFeeOption
    {
        if (!PaymentRules::feeOption() || !$optionId || $enrollment->is_free_card) {
            return null;
        }

        $option = ClassCategoryFeeOption::query()
            ->where('id', (int) $optionId)
            ->where('class_category_fee_id', $enrollment->class_category_fee_id)
            ->where('is_active', true)
            ->first();

        if (!$option) {
            throw new \InvalidArgumentException('The selected fee option is not available for this class.');
        }

        return $option;
    }
}
