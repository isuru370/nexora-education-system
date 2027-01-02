<?php

namespace App\Services\Web\Student;

use App\Models\ActivityLog;
use App\Models\Student;
use App\Models\StudentPortalLogin;
use App\Services\ParentHub\ParentHubService;
use App\Services\SmsService;
use App\Support\StudentLoginSms;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * "Send login details" on a student's page: makes the Parent App login if
 * there is none, gives it a new password, registers the student in the
 * Parent Hub and sends username + password to the guardian mobile.
 */
class StudentLoginSender
{
    public function __construct(
        protected ParentHubService $parentHub
    ) {}

    /**
     * @throws DomainException
     */
    public function send(Student $student): string
    {
        $mobile = trim((string) $student->guardian_mobile);

        if ($mobile === '') {
            throw new DomainException('This student has no guardian mobile number. Add it first.');
        }

        if (!$student->is_active) {
            throw new DomainException('This student is not active.');
        }

        if ($this->parentHub->missingSettings()) {
            throw new DomainException('The Parent Hub is not set up on this system (PARENT_HUB_URL / PARENT_HUB_SECRET).');
        }

        // the hub must know the student, or the login cannot work
        if (!$this->parentHub->registerStudent($student->custom_id, $student->custom_id)) {
            throw new DomainException('The Parent Hub could not be reached. Nothing was changed. Please try again.');
        }

        $password = StudentLoginSms::newPassword();

        DB::transaction(function () use ($student, $password) {
            $login = StudentPortalLogin::query()->firstOrNew(['student_id' => $student->id]);
            $login->fill([
                'username' => $student->custom_id,
                'is_verified' => true,
                'is_active' => true,
            ]);
            $login->password = $password;   // hashed by the model
            $login->save();
        });

        // Login SMS: NexoraIT account (not the institute's SMS balance)
        $result = SmsService::system()->sendSms($mobile, StudentLoginSms::message($student->custom_id, $password));

        ActivityLog::create([
            'branch_id' => $student->branch_id,
            'table_name' => 'student_portal_logins',
            'record_id' => $student->id,
            'action' => 'login_details_sent',
            'old_values' => null,
            'new_values' => ['username' => $student->custom_id, 'sms' => (bool) ($result['success'] ?? false)],
            'user_id' => auth()->id(),
        ]);

        if (!($result['success'] ?? false)) {
            throw new DomainException('The new password is saved, but the SMS could not be sent. Check the SMS account and press the button again.');
        }

        return 'Login details sent to the guardian mobile (ending ' . substr(preg_replace('/\D/', '', $mobile), -3) . ').';
    }
}
