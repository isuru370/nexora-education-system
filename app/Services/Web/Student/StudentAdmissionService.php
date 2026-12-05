<?php

namespace App\Services\Web\Student;

use App\Models\Admission;
use App\Models\AdmissionPayment;
use App\Models\Student;
use App\Services\Branch\BranchAccessService;
use App\Services\Web\Receipt\ReceiptNumberService;
use Illuminate\Support\Facades\DB;

class StudentAdmissionService
{
    public function __construct(
        private BranchAccessService $branchAccessService,
        private ReceiptNumberService $receiptNumberService
    ) {
    }

    /**
     * Create admission payment for a student.
     *
     * The student's primary branch is used
     * as the admission payment branch.
     */
    /**
     * @param  \DateTimeInterface|null  $paidAt         offline (staff app): when it was paid
     * @param  string|null              $receiptNumber  offline: the receipt the phone printed
     */
    public function createAdmissionPayment(
        Student $student,
        int $admissionId,
        ?\DateTimeInterface $paidAt = null,
        ?string $receiptNumber = null
    ): ?AdmissionPayment {
        $branchId = (int) $student->branch_id;

        if (!$this->branchAccessService->canAccessBranch($branchId)) {
            abort(403, 'You do not have access to this branch.');
        }

        return DB::transaction(function () use (
            $student,
            $admissionId,
            $branchId,
            $paidAt,
            $receiptNumber
        ) {
            $student = Student::query()
                ->lockForUpdate()
                ->findOrFail($student->id);

            $admission = Admission::query()
                ->active()
                ->findOrFail($admissionId);

            $payment = AdmissionPayment::create([
                'branch_id' => $branchId,
                'student_id' => $student->id,
                'admission_id' => $admission->id,
                'amount' => $admission->amount,
                'payment_method' => 'cash',
                'status' => AdmissionPayment::STATUS_PAID,
                'paid_at' => $paidAt ?? now(),
                // offline staff app: the phone's receipt (OF-...) is kept, the REC number is the receipt
                'receipt_number' => $this->receiptNumberService->generate(),
                'offline_receipt_number' => $receiptNumber ? mb_substr(trim($receiptNumber), 0, 50) : null,
                'user_id' => auth()->id(),
            ]);

            $student->update([
                'admission' => true,
            ]);

            return $payment->load([
                'admission',
                'student',
                'branch',
            ]);
        });
    }

    /**
     * Sync admission payment for student update.
     *
     * The student's primary branch is used
     * as the admission payment branch.
     */
    public function syncAdmissionPayment(
        Student $student,
        bool $hasAdmission,
        ?int $admissionId
    ): void {
        $branchId = (int) $student->branch_id;

        if (!$this->branchAccessService->canAccessBranch($branchId)) {
            abort(403, 'You do not have access to this branch.');
        }

        DB::transaction(function () use (
            $student,
            $hasAdmission,
            $admissionId,
            $branchId
        ) {
            $student = Student::query()
                ->lockForUpdate()
                ->findOrFail($student->id);

            $latestPayment = AdmissionPayment::query()
                ->where('student_id', $student->id)
                ->where('branch_id', $branchId)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($hasAdmission && $admissionId) {
                $admission = Admission::query()
                    ->active()
                    ->findOrFail($admissionId);

                if ($latestPayment && $latestPayment->status === AdmissionPayment::STATUS_PAID) {
                    // Already paid (at registration, on the phone or the web): editing
                    // the student does not take the fee again. Its date and cashier
                    // stay, so it stays in the month's collection it was paid in.
                    // Only a different admission (fee type) is corrected.
                    if ((int) $latestPayment->admission_id !== (int) $admission->id) {
                        $latestPayment->update([
                            'admission_id' => $admission->id,
                            'amount' => $admission->amount,
                        ]);
                    }
                } else {
                    // Not paid yet, or cancelled before: the fee is taken now
                    // (a new receipt, in this month's collection).
                    AdmissionPayment::create([
                        'branch_id' => $branchId,
                        'student_id' => $student->id,
                        'admission_id' => $admission->id,
                        'amount' => $admission->amount,
                        'payment_method' => 'cash',
                        'status' => AdmissionPayment::STATUS_PAID,
                        'paid_at' => now(),
                        'receipt_number' => $this->receiptNumberService->generate(),
                        'user_id' => auth()->id(),
                    ]);
                }

                $student->update([
                    'admission' => true,
                ]);

                return;
            }

            if (
                $latestPayment &&
                $latestPayment->status !== AdmissionPayment::STATUS_CANCELLED
            ) {
                $latestPayment->update([
                    'status' => AdmissionPayment::STATUS_CANCELLED,
                ]);
            }

            $student->update([
                'admission' => false,
            ]);
        });
    }
}