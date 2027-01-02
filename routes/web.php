<?php



use App\Http\Controllers\Web\ActivityLog\ActivityLogController;
use App\Http\Controllers\Web\AppSetup\AppSetupController;
use App\Http\Controllers\Web\PaymentRules\PaymentRulesController;
use App\Http\Controllers\Web\CardDesigner\CardDesignerController;
use App\Http\Controllers\Web\Welfare\WelfareController;
use App\Http\Controllers\Web\Student\AutoDisabledStudentController;

use App\Http\Controllers\Web\OrganizerPayment\OrganizerPaymentController;

use App\Http\Controllers\Web\User\SystemUserController;

use App\Http\Controllers\Web\Auth\LoginController;


use App\Http\Controllers\Web\Setting\DatabaseBackupController;
use App\Http\Controllers\Web\Setting\NotificationSettingController;
use App\Http\Controllers\Web\Setting\SmsTemplateController;

use App\Http\Controllers\Web\Exam\ExamController;

use App\Http\Controllers\Web\ExtraIncome\ExtraIncomeController;

use App\Http\Controllers\Web\Notification\FcmTokenController;

use App\Http\Controllers\Web\Auth\ForgotPasswordController;

use App\Http\Controllers\Web\StudentImage\ImageUploadController;

use App\Http\Controllers\Web\InstituteExpense\InstituteExpenseController;




use App\Http\Controllers\Web\Log\LogController;

use App\Http\Controllers\Web\Attendance\MonthlyClassAttendanceReportController;

use App\Http\Controllers\Web\Notification\NotificationController;



use App\Http\Controllers\Web\StudentImage\StudentImageController;


use App\Http\Controllers\Web\Attendance\TodayAttendanceController;

use App\Http\Controllers\Web\User\UserController;


use App\Http\Controllers\Web\User\UserProfileController;
use App\Http\Controllers\Web\Admission\AdmissionController;
use App\Http\Controllers\Web\Admission\AdmissionPaymentController;
use App\Http\Controllers\Web\Attendance\AttendanceController;
use App\Http\Controllers\Web\Branch\BranchController;
use App\Http\Controllers\Web\ClassCategory\ClassCategoryController;
use App\Http\Controllers\Web\ClassCategoryFee\ClassCategoryFeeController;
use App\Http\Controllers\Web\ClassCategoryFeeOption\ClassCategoryFeeOptionController;
use App\Http\Controllers\Web\ClassHall\ClassHallController;
use App\Http\Controllers\Web\ClassSchedule\ClassScheduleController;
use App\Http\Controllers\Web\ClassSchedule\ClassTimeTableController;
use App\Http\Controllers\Web\Dashboard\DashboardController;
use App\Http\Controllers\Web\GenerateStudentId\GenerateStudentIdController;
use App\Http\Controllers\Web\MonthlyReport\MonthlyReportController;
use App\Http\Controllers\Web\Report\DailyCollectionReportController;
use App\Http\Controllers\Web\Report\InstituteIncomeReportController;
use App\Http\Controllers\Web\Report\MonthlyCollectionReportController;
use App\Http\Controllers\Web\Report\TeacherCollectionReportController;
use App\Http\Controllers\Web\PaymentReminder\PaymentReminderController;
use App\Http\Controllers\Web\Organizer\OrganizerController;
use App\Http\Controllers\Web\Payment\PaymentController;
use App\Http\Controllers\Web\Payment\PaymentHistoryController;
use App\Http\Controllers\Web\Receipt\ReceiptController;
use App\Http\Controllers\Web\Report\AnnualReportController;
use App\Http\Controllers\Web\Report\BranchCollectionReportController;
use App\Http\Controllers\Web\Student\StudentCardRegistrationController;
use App\Http\Controllers\Web\Student\StudentController;
use App\Http\Controllers\Web\Student\StudentTemporaryRegistrationController;
use App\Http\Controllers\Web\StudentCard\StudentCardController;
use App\Http\Controllers\Web\StudentClass\ClassImportController;
use App\Http\Controllers\Web\StudentClass\StudentClassController;
use App\Http\Controllers\Web\StudentClass\StudentClassManagementController;
use App\Http\Controllers\Web\StudentClassEnrollment\StudentClassEnrollmentController;
use App\Http\Controllers\Web\Teacher\TeacherController;
use App\Http\Controllers\Web\TeacherSalary\TeacherSalaryController;
use App\Http\Controllers\Web\CashClosing\CashClosingController;
use App\Http\Controllers\Web\TemporaryCard\TemporaryIDCardController;
use App\Http\Controllers\Web\ClassPromotion\ClassPromotionController;
use App\Http\Controllers\Web\GradeClosure\CloseGradeController;
use App\Support\CardAccess;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\Mail;

use Illuminate\Support\Facades\Route;



/*

|--------------------------------------------------------------------------

| Public Routes

|--------------------------------------------------------------------------

*/



Route::get('/', function () {

    if (auth()->check()) {
        return redirect('/dashboard');
    }

    // The NexoraIT EDU product page is only for edu.nexorait.lk
    // (php artisan nexora:feature landing_page on). Institutes: login.
    if (!feature('landing_page')) {
        return redirect()->route('login');
    }

    return view('welcome');
})->name('welcome');





Route::get('/contact_administrator', function () {

    return view('contact_administrator');
})->name('contact_administrator');



Route::post('/contact_administrator', function (Request $request) {

    $validated = $request->validate([

        'full_name'  => ['required', 'string', 'max:100'],

        'email'      => ['required', 'email', 'max:150'],

        'phone'      => ['required', 'string', 'max:20'],

        'subject'    => ['required', 'string', 'max:150'],

        'message'    => ['required', 'string', 'max:5000'],

        'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx,jpg,jpeg,png'],

    ]);



    $toEmail = 'info@nexorait.lk';



    Mail::send('emails.contact_administrator', [

        'data' => $validated,

    ], function ($mail) use ($validated, $toEmail, $request) {

        $mail->to($toEmail)

            ->subject('Contact Form: ' . $validated['subject'])

            ->replyTo($validated['email'], $validated['full_name']);



        if ($request->hasFile('attachment')) {

            $file = $request->file('attachment');



            $mail->attach($file->getRealPath(), [

                'as' => $file->getClientOriginalName(),

                'mime' => $file->getMimeType(),

            ]);
        }
    });



    return back()->with('success', 'Your message has been sent successfully.');
})->name('contact_administrator.send');





/*

|--------------------------------------------------------------------------

| Forgot Password

|--------------------------------------------------------------------------

*/



Route::prefix('forgot-password')

    ->controller(ForgotPasswordController::class)

    ->group(function () {



        Route::get('/', 'index')->name('forgot_password.form');

        Route::post('/send-otp', 'sendOtp')->name('forgot_password.send_otp');

        Route::post('/verify-otp', 'verifyOtp')->name('forgot_password.verify_otp');

        Route::post('/resend-otp', 'resendOtp')->name('forgot_password.resend_otp');

        Route::post('/reset-password', 'updatePassword')->name('forgot_password.reset');
    });





/*

|--------------------------------------------------------------------------

| Authentication

|--------------------------------------------------------------------------

*/



// Login

Route::get('/login', function () {
    return view('auth.login');
})->name('login');



Route::post(

    '/login',

    [LoginController::class, 'login']

)->name('login.post');



// Logout

Route::post(

    '/logout',

    [LoginController::class, 'logout']

)->name('logout')->middleware('role:ADMIN,BRANCH_ADMIN,USER');





/*

|--------------------------------------------------------------------------

| Protected Admin Routes

|--------------------------------------------------------------------------

|

| Only authenticated active users

|

*/



Route::middleware([

    'auth',

    'user.active',

    'role:SUPER_ADMIN'

])->group(function () {

    /*

|--------------------------------------------------------------------------

|  Laravel Logs

|--------------------------------------------------------------------------

*/



    Route::get(

        '/logs/laravel',

        [LogController::class, 'index']

    )->name('logs.laravel.index')->middleware('role:SUPER_ADMIN');



    Route::get('/logs/laravel/content', [LogController::class, 'content'])

        ->name('logs.laravel.content')->middleware('role:SUPER_ADMIN');



    Route::post(

        '/logs/laravel/clear',

        [LogController::class, 'clear']

    )->name('logs.laravel.clear')->middleware('role:SUPER_ADMIN');



    Route::get(

        '/logs/laravel/download',

        [LogController::class, 'download']

    )->name('logs.laravel.download')->middleware('role:SUPER_ADMIN');



    Route::get(

        '/logs/laravel/stats',

        [LogController::class, 'stats']

    )

        ->name('logs.laravel.stats')->middleware('role:SUPER_ADMIN');
});



Route::middleware([

    'auth',

    'user.active',

])->prefix('admin')

    ->name('admin.')

    ->group(function () {

        Route::get('/profile', [UserProfileController::class, 'index'])

            ->name('profile.index')->middleware('role:ADMIN,BRANCH_ADMIN,USER');



        Route::post('/profile', [UserProfileController::class, 'update'])

            ->name('profile.update')->middleware('role:ADMIN,BRANCH_ADMIN,USER');



        Route::post('/profile/password', [UserProfileController::class, 'changePassword'])

            ->name('profile.password')->middleware('role:ADMIN,BRANCH_ADMIN,USER');



        Route::middleware('role:ADMIN')->group(function () {

            Route::resource(

                'system-users',

                SystemUserController::class

            );
        });



        Route::get('system-users/export/excel', [SystemUserController::class, 'exportExcel'])

            ->name('system-users.export.excel')->middleware('role:ADMIN,BRANCH_ADMIN,USER');



        Route::get('system-users/export/pdf', [SystemUserController::class, 'exportPdf'])

            ->name('system-users.export.pdf')->middleware('role:ADMIN,BRANCH_ADMIN,USER');

        /*

        |--------------------------------------------------------------------------

        | Student Image Upload

        |--------------------------------------------------------------------------

        */



        Route::post(

            '/upload/student-image',

            [ImageUploadController::class, 'uploadStudentImage']

        )->name('upload.student.image')->middleware('role:ADMIN,BRANCH_ADMIN,USER');



        Route::post(

            '/upload/quick-photo',

            [ImageUploadController::class, 'uploadQuickPhoto']

        )->name('upload.quick.photo')->middleware('role:ADMIN,BRANCH_ADMIN,USER');



        Route::delete(

            '/upload/delete',

            [ImageUploadController::class, 'delete']

        )->name('upload.delete')->middleware('role:ADMIN,BRANCH_ADMIN,USER');



        /*

        |--------------------------------------------------------------------------

        | Attendance

        |--------------------------------------------------------------------------

        */



        Route::get('/attendance', function () {

            return view('attendance.index');
        })->name('attendance.index')->middleware('role:ADMIN,BRANCH_ADMIN,USER');


        /*

|--------------------------------------------------------------------------

| STUDENT EXAM

|--------------------------------------------------------------------------

*/



        // Upcoming exams view

        Route::get(

            'exams/upcoming',

            [ExamController::class, 'upcoming']

        )->name('exams.upcoming')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Exam counts for dashboard

        Route::get(

            'exams/counts',

            [ExamController::class, 'counts']

        )->name('exams.counts')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Export Excel

        Route::get(

            'exams/export/excel',

            [ExamController::class, 'exportExcel']

        )->name('exams.export.excel')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Export PDF

        Route::get(

            'exams/export/pdf',

            [ExamController::class, 'exportPdf']

        )->name('exams.export.pdf')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Hall availability check (AJAX)

        Route::get(

            'exams/check-hall-availability',

            [

                ExamController::class,

                'checkHallAvailability'

            ]

        )->name('exams.check-hall-availability')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Class search (AJAX) - must be above the resource routes,
        // otherwise exams/{exam} catches "search-classes"
        Route::get(
            'exams/search-classes',
            [ExamController::class, 'searchClasses']
        )->name('exams.search-classes')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');

        // Get categories by class (AJAX)

        Route::get(

            'exams/get-categories',

            [ExamController::class, 'getCategoriesByClass']

        )->name('exams.get-categories')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Resource routes

        Route::middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER')->group(function () {

            Route::resource(

                'exams',

                ExamController::class

            )->except(['destroy']);
        });



        // Delete (soft delete)

        Route::delete(

            'exams/{exam}',

            [ExamController::class, 'destroy']

        )->name('exams.destroy')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Cancel exam

        Route::post(

            'exams/{exam}/cancel',

            [ExamController::class, 'cancel']

        )->name('exams.cancel')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Quick status update

        Route::put(

            'exams/{exam}/status',

            [ExamController::class, 'updateStatus']

        )->name('exams.update-status')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');






        /*

|--------------------------------------------------------------------------

| EXAM RESULTS / MARK ENTRY

|--------------------------------------------------------------------------

*/



        // Mark entry page

        Route::get(

            'exams/{exam}/mark-entry',

            [ExamController::class, 'markEntry']

        )->name('exams.mark-entry')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Save student marks

        Route::post(

            'exams/{exam}/save-marks',

            [ExamController::class, 'saveMarks']

        )->name('exams.save-marks')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // View exam results

        Route::get(

            'exams/{exam}/results',

            [ExamController::class, 'results']

        )->name('exams.results')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        // Recalculate ranks

        Route::post(

            'exams/{exam}/recalculate-ranks',

            [ExamController::class, 'recalculateRanks']

        )->name('exams.recalculate-ranks')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        Route::get(

            'exams/{exam}/results/excel',

            [ExamController::class, 'exportResultsExcel']

        )->name('exams.results.excel')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');



        Route::get(

            'exams/{exam}/results/pdf',

            [ExamController::class, 'exportResultsPdf']

        )->name('exams.results.pdf')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');





        /*

        |--------------------------------------------------------------------------

        | Organizer Payments

        |--------------------------------------------------------------------------

        */



        Route::get('/organizer-payments', [

            OrganizerPaymentController::class,

            'index'

        ])->name('organizer-payments.index')->middleware('role:ADMIN,BRANCH_ADMIN');



        Route::get('/organizer-payments/{organizer}/pay', [

            OrganizerPaymentController::class,

            'pay'

        ])->name('organizer-payments.pay')->middleware('role:ADMIN,BRANCH_ADMIN');



        Route::post('/organizer-payments/{organizer}/store', [

            OrganizerPaymentController::class,

            'store'

        ])->name('organizer-payments.store')->middleware('role:ADMIN,BRANCH_ADMIN');



        Route::delete('/organizer-payments/{organizerPayment}', [

            OrganizerPaymentController::class,

            'destroy'

        ])->name('organizer-payments.destroy')->middleware('role:ADMIN,BRANCH_ADMIN');



        Route::get('/organizer-payments/{organizer}/salary-slip', [

            OrganizerPaymentController::class,

            'salarySlip'

        ])->name('organizer-payments.salary-slip')->middleware('role:ADMIN,BRANCH_ADMIN');



        Route::post('/organizer-payments/{organizer}/adjustment', [

            OrganizerPaymentController::class,

            'storeAdjustment'

        ])->name('organizer-payments.adjustment-store')->middleware('role:ADMIN,BRANCH_ADMIN');

        /*

        |--------------------------------------------------------------------------

        | Extra Incomes

        |--------------------------------------------------------------------------

        */



        // Branch Admin: only their branches (BranchScoped in the controller)
        Route::middleware('role:ADMIN,BRANCH_ADMIN')->group(function () {

            Route::resource(

                'extra-incomes',

                ExtraIncomeController::class

            );
        });







        Route::get('/student-images', [StudentImageController::class, 'index'])

            ->name('student-images.index')->middleware('role:ADMIN,BRANCH_ADMIN,USER');



        Route::post('/student-images/{quickPhoto}/assign', [StudentImageController::class, 'assign'])

            ->name('student-images.assign')->middleware('role:ADMIN,BRANCH_ADMIN,USER');



        /*

|--------------------------------------------------------------------------

| Institute Expenses

|--------------------------------------------------------------------------

*/



        // Branch Admin: only their branches (BranchScoped in the controller)
        Route::middleware('role:ADMIN,BRANCH_ADMIN')->group(function () {



            Route::resource(

                'institute-expenses',

                InstituteExpenseController::class

            );



            Route::patch(

                'institute-expenses/{instituteExpense}/toggle-status',

                [InstituteExpenseController::class, 'toggleStatus']

            )->name(

                'institute-expenses.toggle-status'

            );
        });



        Route::get('/today-attendance', [TodayAttendanceController::class, 'index'])

            ->name('today-attendance.index')->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');




















        /*

|--------------------------------------------------------------------------

| System Setting

|--------------------------------------------------------------------------

*/



        Route::middleware('role:ADMIN')->group(function () {

            Route::get('setting', [DatabaseBackupController::class, 'index'])

                ->name('setting.index');



            // Database backup: Super Admin (Nexora) only
            Route::get('setting/backup/export', [DatabaseBackupController::class, 'export'])
                ->middleware('role:SUPER_ADMIN')
                ->name('setting.backup.export');

            Route::post('setting/backup/import', [DatabaseBackupController::class, 'import'])
                ->middleware('role:SUPER_ADMIN')
                ->name('setting.backup.import');

            // Parent notifications: on / off + push or SMS (whole system)
            Route::get('setting/notifications', [NotificationSettingController::class, 'index'])
                ->name('setting.notifications');

            Route::put('setting/notifications', [NotificationSettingController::class, 'update'])
                ->name('setting.notifications.update');

            // SMS texts parents get + cost of one SMS
            Route::get('setting/sms-templates', [SmsTemplateController::class, 'index'])
                ->name('setting.sms-templates');

            Route::put('setting/sms-templates', [SmsTemplateController::class, 'update'])
                ->name('setting.sms-templates.update');

            Route::post('setting/sms-templates/test', [SmsTemplateController::class, 'test'])
                ->middleware('throttle:10,1')
                ->name('setting.sms-templates.test');

            // Receipt: what the class payment receipt shows
            Route::get('setting/receipt', [\App\Http\Controllers\Web\ReceiptSettings\ReceiptSettingsController::class, 'index'])
                ->name('setting.receipt');

            Route::put('setting/receipt', [\App\Http\Controllers\Web\ReceiptSettings\ReceiptSettingsController::class, 'update'])
                ->name('setting.receipt.update');

            // Teacher App: what teachers can do in the staff app + their class day requests
            Route::get('setting/teacher-app', [\App\Http\Controllers\Web\TeacherApp\TeacherAppController::class, 'index'])
                ->name('setting.teacher-app');

            Route::put('setting/teacher-app', [\App\Http\Controllers\Web\TeacherApp\TeacherAppController::class, 'update'])
                ->name('setting.teacher-app.update');

            Route::get('setting/teacher-requests', [\App\Http\Controllers\Web\TeacherApp\TeacherAppController::class, 'requests'])
                ->name('setting.teacher-requests');

            Route::post('setting/teacher-requests/{id}/approve', [\App\Http\Controllers\Web\TeacherApp\TeacherAppController::class, 'approve'])
                ->whereNumber('id')
                ->name('setting.teacher-requests.approve');

            Route::post('setting/teacher-requests/{id}/reject', [\App\Http\Controllers\Web\TeacherApp\TeacherAppController::class, 'reject'])
                ->whereNumber('id')
                ->name('setting.teacher-requests.reject');
        });



        /*

|--------------------------------------------------------------------------

|  Activity Logs

|--------------------------------------------------------------------------

*/



        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index')->middleware('role:ADMIN');

        Route::get('/activity-logs/export', [ActivityLogController::class, 'export'])->name('activity-logs.export')->middleware('role:ADMIN');

        Route::post('/activity-logs/clear', [ActivityLogController::class, 'clearOld'])->name('activity-logs.clear')->middleware('role:ADMIN');





        // Notification Routes

        Route::prefix('notifications')

            ->name('notifications.')

            ->middleware('role:ADMIN,BRANCH_ADMIN,USER')

            // {id} is a number, so /export and /cleanup reach their own actions
            ->where(['id' => '[0-9]+'])

            ->group(function () {



                // List all notifications

                Route::get('/', [NotificationController::class, 'index'])

                    ->name('index');



                // Create notification

                Route::get('/create', [NotificationController::class, 'create'])

                    ->name('create');



                // Store notification

                Route::post('/', [NotificationController::class, 'store'])

                    ->name('store');



                // Bulk send notification

                Route::post('/bulk', [NotificationController::class, 'sendBulk'])

                    ->name('bulk');



                // Show single notification

                Route::get('/{id}', [NotificationController::class, 'show'])

                    ->name('show');



                // Mark as read

                Route::post('/{id}/read', [NotificationController::class, 'markAsRead'])

                    ->name('mark-read');



                // Mark all as read

                Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead'])

                    ->name('mark-all-read');



                // Retry failed notification

                Route::post('/{id}/retry', [NotificationController::class, 'retry'])

                    ->name('retry');



                // Cancel notification

                Route::post('/{id}/cancel', [NotificationController::class, 'cancel'])

                    ->name('cancel');



                // Delete notification

                Route::delete('/{id}', [NotificationController::class, 'destroy'])

                    ->name('destroy');



                // Delete old notifications

                Route::delete('/cleanup', [NotificationController::class, 'deleteOld'])

                    ->name('cleanup');



                // Export notifications

                Route::get('/export', [NotificationController::class, 'export'])

                    ->name('export');
            });







        // ============================================

        // FCM TOKEN ROUTES

        // ============================================

        Route::prefix('fcm-tokens')

            ->name('fcm-tokens.')

            ->middleware('role:ADMIN')

            ->group(function () {



                // List all tokens

                Route::get('/', [FcmTokenController::class, 'index'])

                    ->name('index');




                // Show single token

                Route::get('/{id}', [FcmTokenController::class, 'show'])->whereNumber('id')

                    ->name('show');




                // Student tokens

                Route::get('/student/{studentId}', [FcmTokenController::class, 'studentTokens'])

                    ->name('student');




                // Activate token

                Route::post('/{id}/activate', [FcmTokenController::class, 'activate'])->whereNumber('id')

                    ->name('activate');




                // Deactivate token

                Route::post('/{id}/deactivate', [FcmTokenController::class, 'deactivate'])->whereNumber('id')

                    ->name('deactivate');




                // Delete token

                Route::delete('/{id}', [FcmTokenController::class, 'destroy'])->whereNumber('id')

                    ->name('destroy');




                // Delete all inactive tokens

                Route::delete('/inactive/delete', [FcmTokenController::class, 'deleteInactive'])

                    ->name('delete-inactive');




                // Export tokens

                Route::get('/export', [FcmTokenController::class, 'export'])

                    ->name('export');




                // Stats (AJAX)

                Route::get('/stats', [FcmTokenController::class, 'stats'])

                    ->name('stats');
            });


        /*

|--------------------------------------------------------------------------

| User Management

|--------------------------------------------------------------------------

*/



        Route::middleware('role:ADMIN')->group(function () {

            Route::resource('users', UserController::class);
        });



        // Toggle Active Status

        Route::patch(

            'users/{user}/toggle-active',

            [UserController::class, 'toggleActive']

        )->name('users.toggleActive')->middleware('role:ADMIN');



        // Change Password

        Route::patch(

            'users/{user}/change-password',

            [UserController::class, 'changePassword']

        )->name('users.changePassword')->middleware('role:ADMIN');



        // Restore Soft Deleted User

        Route::post(

            'users/{id}/restore',

            [UserController::class, 'restore']

        )->name('users.restore')->middleware('role:ADMIN');



        // Force Delete User

        Route::delete(

            'users/{id}/force-delete',

            [UserController::class, 'forceDelete']

        )->name('users.forceDelete')->middleware('role:ADMIN');



        // Bulk Actions

        Route::post(

            'users/bulk-action',

            [UserController::class, 'bulkAction']

        )->name('users.bulkAction')->middleware('role:ADMIN');



        // Export Routes

        Route::get(

            'users-export/excel',

            [UserController::class, 'exportExcel']

        )->name('users.exportExcel')->middleware('role:ADMIN');



        Route::get(

            'users-export/pdf',

            [UserController::class, 'exportPdf']

        )->name('users.exportPdf')->middleware('role:ADMIN');



        // API Routes for AJAX

        Route::get(

            'api/user-types',

            [UserController::class, 'getUserTypes']

        )->name('api.user-types')->middleware('role:ADMIN');



        Route::get(

            'api/users/stats',

            [UserController::class, 'getStats']

        )->name('api.users.stats')->middleware('role:ADMIN');










        // Monthly class attendance (admin, branch admin: own branches)
        Route::middleware('role:ADMIN,BRANCH_ADMIN')->group(function () {
            Route::get('/monthly-class-attendance-report', [MonthlyClassAttendanceReportController::class, 'index'])
                ->name('monthly-class-attendance-report.index');

            Route::get('/monthly-class-attendance-report/export', [MonthlyClassAttendanceReportController::class, 'export'])
                ->name('monthly-class-attendance-report.export');

            Route::get('/monthly-class-attendance-report/pdf', [MonthlyClassAttendanceReportController::class, 'pdf'])
                ->name('monthly-class-attendance-report.pdf');
        });
    });

Route::prefix('student-cards')
    ->name('student-cards.')
    ->controller(StudentCardController::class)
    // card stock (pre-printed permanent cards): permanent-card institutes only.
    // Temporary-card institutes print the permanent card on Generate Student ID.
    ->middleware('card.mode:permanent')
    ->group(function () {

        // Card inventory
        Route::get('/', [StudentCardController::class, 'index'])
            ->name('index')->middleware([
                'auth',
                'role:' . CardAccess::VIEW_ROLES,
            ]);

        // Generate cards
        Route::get('/generate', [StudentCardController::class, 'generate'])
            ->name('generate')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::GENERATE_ROLES,
            ]);

        Route::post('/generate', [StudentCardController::class, 'generateCards'])
            ->name('generate.store')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::GENERATE_ROLES,
            ]);

        // Available cards
        Route::get('/available', [StudentCardController::class, 'available'])
            ->name('available')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::VIEW_ROLES,
            ]);

        // Search cards
        Route::get('/search', [StudentCardController::class, 'search'])
            ->name('search')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::VIEW_ROLES,
            ]);

        // Preview cards
        Route::get('/preview', [StudentCardController::class, 'preview'])
            ->name('preview')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::DOWNLOAD_ROLES,
            ]);

        // Check current student card
        Route::post('/check-current-card', [StudentCardController::class, 'checkCurrentCard'])
            ->name('check-current-card')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::ASSIGN_ROLES,
            ]);

        // Assign card form
        Route::get('/assign', [StudentCardController::class, 'assignForm'])
            ->name('assign-form')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::ASSIGN_ROLES,
            ]);

        // Assign card
        Route::post('/assign', [StudentCardController::class, 'assign'])
            ->name('assign')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::ASSIGN_ROLES,
            ]);

        // Student card history
        Route::get('/students/{student}/history', [StudentCardController::class, 'history'])
            ->name('history')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::VIEW_ROLES,
            ]);

        // Branch sequences
        Route::get('/branch-sequences', [
            StudentCardController::class,
            'branchSequences'
        ])->name('branch-sequences')->middleware([
            'auth',
            'user.active',
            'role:' . CardAccess::VIEW_ROLES,
        ]);


        // Replace card form
        Route::get('/{card}/replace', [StudentCardController::class, 'replaceForm'])
            ->name('replace-form')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::MANAGE_ROLES,
            ]);

        // Replace card
        Route::put('/{card}/replace', [StudentCardController::class, 'replace'])
            ->name('replace')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::MANAGE_ROLES,
            ]);

        // Mark card as lost
        Route::patch('/{card}/lost', [StudentCardController::class, 'markLost'])
            ->name('lost')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::MANAGE_ROLES,
            ]);

        // Mark card as damaged
        Route::patch('/{card}/damaged', [StudentCardController::class, 'markDamaged'])
            ->name('damaged')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::MANAGE_ROLES,
            ]);

        // Deactivate card
        Route::patch('/{card}/deactivate', [StudentCardController::class, 'deactivate'])
            ->name('deactivate')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::MANAGE_ROLES,
            ]);

        // Card details — keep this after static routes
        Route::get('/{card}', [StudentCardController::class, 'show'])
            ->name('show')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::VIEW_ROLES,
            ]);
    });


/*
|--------------------------------------------------------------------------
| Generate Student ID
|--------------------------------------------------------------------------
*/

Route::prefix('generate-student-id')
    ->name('generate-student-id.')
    ->controller(GenerateStudentIdController::class)
    // permanent-card institutes get pre-printed cards: nothing to generate
    ->middleware('card.mode:temporary')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Index - Display student ID card generation page
        |--------------------------------------------------------------------------
        */
        Route::get('/', 'index')
            ->name('index')
            ->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::DOWNLOAD_ROLES,
            ]);

        // Each download is recorded; from the 2nd one a card fee is chosen
        Route::post('/{student}/download', 'recordDownload')
            ->name('download')
            ->middleware(['auth', 'user.active', 'role:' . CardAccess::DOWNLOAD_ROLES]);

        // Bulk: only students never downloaded before
        Route::post('/bulk-download', 'recordBulkDownload')
            ->name('bulk-download')
            ->middleware(['auth', 'user.active', 'role:' . CardAccess::DOWNLOAD_ROLES]);

    });

/*
|--------------------------------------------------------------------------
| Temporary ID Cards
|--------------------------------------------------------------------------
*/

Route::prefix('temporary_id_cards')
    ->name('temporary_id_cards.')
    ->controller(TemporaryIDCardController::class)
    ->middleware('card.mode:temporary')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Index - List all temporary ID cards
        |--------------------------------------------------------------------------
        */
        Route::get('/', 'index')
            ->name('index')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::VIEW_ROLES,
            ]);

        /*
        |--------------------------------------------------------------------------
        | Create - Show create form
        |--------------------------------------------------------------------------
        */
        Route::get('/create', 'create')
            ->name('create')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::GENERATE_ROLES,
            ]);

        /*
        |--------------------------------------------------------------------------
        | Store - Save new temporary ID cards
        |--------------------------------------------------------------------------
        */
        Route::post('/', 'store')
            ->name('store')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::GENERATE_ROLES,
            ]);

        /*
        |--------------------------------------------------------------------------
        | Preview - Show preview page (empty state)
        |--------------------------------------------------------------------------
        */
        Route::get('/preview', 'preview')
            ->name('preview')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::DOWNLOAD_ROLES,
            ]);

        /*
        |--------------------------------------------------------------------------
        | Generate Preview - Generate preview for a TMP range
        |--------------------------------------------------------------------------
        */
        Route::post('/preview-generate', 'generatePreview')
            ->name('preview-generate')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::DOWNLOAD_ROLES,
            ]);

        /*
        |--------------------------------------------------------------------------
        | Update Status Page - Show status update form
        |--------------------------------------------------------------------------
        */
        Route::get('/status', 'updateStatusPage')
            ->name('update-status')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::MANAGE_ROLES,
            ]);

        /*
        |--------------------------------------------------------------------------
        | Change Status - Update card statuses
        |--------------------------------------------------------------------------
        */
        Route::post('/change-status', 'changeStatus')
            ->name('change-status')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::MANAGE_ROLES,
            ]);

        /*
        |--------------------------------------------------------------------------
        | Download PDF - Range-based PDF
        |--------------------------------------------------------------------------
        */
        Route::post('/download-pdf', 'downloadPdf')
            ->name('download-pdf')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::DOWNLOAD_ROLES,
            ]);

        /*
        |--------------------------------------------------------------------------
        | Download Issued Cards PDF - Statistics report
        |--------------------------------------------------------------------------
        */
        Route::get('/pdf', 'downloadIdCardPdf')
            ->name('pdf')->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::DOWNLOAD_ROLES,
            ]);
    });


/*
|--------------------------------------------------------------------------
| Student Card Registration
|--------------------------------------------------------------------------
*/

Route::prefix('student-card-registration')
    ->name('student-card-registration.')
    ->controller(StudentCardRegistrationController::class)
    ->middleware('card.mode:permanent')
    ->group(function () {

        Route::get('/', 'create')
            ->name('create')
            ->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::ASSIGN_ROLES,
            ]);

        Route::post('/', 'store')
            ->name('store')
            ->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::ASSIGN_ROLES,
            ]);
    });


/*
|--------------------------------------------------------------------------
| Student Temporary Registration
|--------------------------------------------------------------------------
*/

Route::prefix('student-temporary-registration')
    ->name('student-temporary-registration.')
    ->controller(StudentTemporaryRegistrationController::class)
    ->middleware('card.mode:temporary')
    ->group(function () {

        Route::get('/', 'create')
            ->name('create')
            ->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::ASSIGN_ROLES,
            ]);

        Route::post('/', 'store')
            ->name('store')
            ->middleware([
                'auth',
                'user.active',
                'role:' . CardAccess::ASSIGN_ROLES,
            ]);
    });


/*
|--------------------------------------------------------------------------
| Student Management
|--------------------------------------------------------------------------
*/

Route::prefix('students')
    ->name('students.')
    ->controller(StudentController::class)
    ->group(function () {

        // List
        Route::get('/', 'index')
            ->name('index')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
            ]);

        // Search
        Route::get('/search', 'search')
            ->name('search')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
            ]);

        // Export Excel
        Route::get('/export/excel', 'exportExcel')
            ->name('export.excel')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
            ]);

        // Export PDF
        Route::get('/export/pdf', 'exportPdf')
            ->name('export.pdf')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
            ]);

        // Export QR Details PDF
        Route::get('/export/qr-details-pdf', 'downloadQrDetailsPdf')
            ->name('export.qr-details-pdf')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
            ]);

        // View
        Route::get('/{student}', 'show')
            ->whereNumber('student')
            ->name('show')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
            ]);

        // Edit
        Route::get('/{student}/edit', 'edit')
            ->whereNumber('student')
            ->name('edit')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
            ]);

        // Update
        Route::put('/{student}', 'update')
            ->whereNumber('student')
            ->name('update')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
            ]);

        // Send the Parent App login details to the guardian mobile
        Route::post('/{student}/send-login', 'sendLogin')
            ->whereNumber('student')
            ->name('send-login')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN',
                'throttle:10,1',
            ]);

        // Toggle Active
        Route::patch('/{student}/toggle-active', 'toggleActive')
            ->whereNumber('student')
            ->name('toggle-active')
            ->middleware([
                'auth',
                'user.active',
                'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
            ]);

        // Delete
        Route::delete('/{student}', 'destroy')
            ->whereNumber('student')
            ->name('destroy')
            ->middleware([
                'auth',
                'user.active',
                'role:ADMIN,BRANCH_ADMIN',
            ]);
    });

/*
|--------------------------------------------------------------------------
| Teacher Management
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth',
    'user.active',
    'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
])
    ->prefix('teachers')
    ->name('teachers.')
    ->controller(TeacherController::class)
    ->group(function () {

        Route::get('/', 'index')
            ->name('index')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('/create', 'create')
            ->name('create')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::post('/', 'store')
            ->name('store')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('/export/excel', 'exportExcel')
            ->name('exportExcel')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('/export/pdf', 'exportPdf')
            ->name('exportPdf')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('{teacher}/login-details', 'loginDetails')
            ->name('loginDetails')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::post('{teacher}/create-login', 'createLogin')
            ->name('create-login')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::post('{teacher}/reset-password', 'resetPassword')
            ->name('reset-password')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::patch('{teacher}/toggle-active', 'toggleActive')
            ->name('toggleActive')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('{teacher}/edit', 'edit')
            ->name('edit')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('{teacher}', 'show')
            ->name('show')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // PUT and PATCH share one route (two routes with one name break route:cache)
        Route::match(['put', 'patch'], '{teacher}', 'update')
            ->name('update')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::delete('{teacher}', 'destroy')
            ->name('destroy')
            ->middleware('role:ADMIN,BRANCH_ADMIN');
    });

/*
        |--------------------------------------------------------------------------

        | Student Classes

        |--------------------------------------------------------------------------
        */


/*
| Classes -> categories -> fee options from a CSV (create + update)
*/
Route::prefix('class-import')
    ->name('class-import.')
    ->controller(ClassImportController::class)
    ->middleware(['auth', 'role:ADMIN,BRANCH_ADMIN'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/template', 'template')->name('template');
        Route::get('/export', 'export')->name('export');
        Route::post('/preview', 'preview')->name('preview')->middleware('throttle:30,1');
        Route::post('/apply', 'apply')->name('apply');
    });

Route::prefix('student-classes')
    ->name('student-classes.')
    ->controller(StudentClassController::class)
    ->group(function () {

        // List classes
        Route::get('/', 'index')
            ->name('index')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Create class form
        Route::get('/create', 'create')
            ->name('create')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Store new class
        Route::post('/', 'store')
            ->name('store')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Add many classes (one teacher / subject, several grades)
        Route::get('/create-many', 'createMany')
            ->name('create-many')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::post('/many', 'storeMany')
            ->name('store-many')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Export classes
        Route::get('/export/excel', 'exportExcel')
            ->name('exportExcel')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('/export/pdf', 'exportPdf')
            ->name('exportPdf')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Search classes (AJAX)
        Route::get('/search', 'search')
            ->name('search')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // View single class
        Route::get('/{studentClass}', 'show')
            ->name('show')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Edit class form
        Route::get('/{studentClass}/edit', 'edit')
            ->name('edit')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Update class
        Route::put('/{studentClass}', 'update')
            ->name('update')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Delete class
        Route::delete('/{studentClass}', 'destroy')
            ->name('destroy')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Toggle active status
        Route::patch('/{studentClass}/toggle-active', 'toggleActive')
            ->name('toggleActive')
            ->middleware('role:ADMIN,BRANCH_ADMIN');

        // Toggle ongoing status
        Route::patch('/{studentClass}/toggle-ongoing', 'toggleOngoing')
            ->name('toggleOngoing')
            ->middleware('role:ADMIN,BRANCH_ADMIN');
    });

/*
|--------------------------------------------------------------------------
| Student Class Management Routes
|--------------------------------------------------------------------------
*/

Route::prefix('student-class-management')
    ->name('student-class-management.')
    ->controller(StudentClassManagementController::class)
    ->middleware(['auth', 'role:ADMIN,BRANCH_ADMIN,USER'])
    ->group(function () {

        Route::get('/', 'index')
            ->name('index');


        // ✅ QR scan — GET
        Route::get('scan/{qrCode}', 'scanQr')
            ->name('scan-qr');


        // ✅ Search — POST (CSRF protection)
        Route::post('search', 'searchStudentClasses')
            ->name('search');


        // ✅ Assign Class — GET (form) + POST (submit)
        Route::get('assign/{studentId?}', 'showAssignClassForm')
            ->name('assign-form');

        Route::post('assign', 'assignClassToStudent')
            ->name('assign');


        Route::get('student/{studentId}', 'showStudentClasses')
            ->name('show')
            ->whereNumber('studentId');


        Route::get('payment/{studentId}/{studentClassId}/{enrollmentId}', 'payment')
            ->name('payment');

        Route::get('attendance/{studentId}/{studentClassId}/{enrollmentId}', 'attendance')
            ->name('attendance');

        Route::get('tute/{studentId}/{studentClassId}/{enrollmentId}', 'tute')
            ->name('tute');


        Route::patch('toggle-class/{enrollmentId}', 'toggleClassStatus')
            ->name('toggle-class');

        Route::patch('deactivate-class/{enrollmentId}', 'deactivateClass')
            ->name('deactivate-class');

        Route::patch('activate-class/{enrollmentId}', 'activateClass')
            ->name('activate-class');

        Route::patch('toggle-all-classes/{studentId}', 'toggleAllClassesStatus')
            ->name('toggle-all-classes');


        Route::get('category-fees/{classId}', 'getCategoryFees')
            ->name('category-fees');
    });

/*
|--------------------------------------------------------------------------
| Class Time Table Routes
|--------------------------------------------------------------------------
*/

Route::prefix('class-time-table')
    ->name('class-time-table.')
    ->controller(ClassTimeTableController::class)
    ->middleware(['auth', 'role:ADMIN,BRANCH_ADMIN,USER,TEACHER'])
    ->group(function () {

        /*
        |------------------------------------------------------------------
        | Weekly Time Table — Page
        |------------------------------------------------------------------
        */
        Route::get('weekly', 'weeklyTimeTable')
            ->name('weekly');


        /*
        |------------------------------------------------------------------
        | Weekly Time Table — PDF Download
        |------------------------------------------------------------------
        */
        Route::get('weekly/pdf', 'downloadPdf')
            ->name('weekly.pdf');


        /*
        |------------------------------------------------------------------
        | Weekly Time Table — Excel Download
        |------------------------------------------------------------------
        */
        Route::get('weekly/excel', 'downloadExcel')
            ->name('weekly.excel');
    });

/*
        |--------------------------------------------------------------------------

        | Class Categories

        |--------------------------------------------------------------------------
        */

Route::prefix('class-categories')
    ->name('class-categories.')
    ->controller(ClassCategoryController::class)
    ->middleware('role:ADMIN,BRANCH_ADMIN')
    ->group(function () {

        // List categories
        Route::get('/', 'index')->name('index');

        // Create category
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');

        // Edit category
        Route::get('/{classCategory}/edit', 'edit')->name('edit');

        // Show category
        Route::get('/{classCategory}', 'show')->name('show');

        // Update category
        Route::put('/{classCategory}', 'update')->name('update');

        // Delete category
        Route::delete('/{classCategory}', 'destroy')->name('destroy');

        // Activate / deactivate category
        Route::patch('/{classCategory}/toggle-active', 'toggleActive')
            ->name('toggleActive');
    });

/*

        |--------------------------------------------------------------------------

        | Class Category Fees

        |--------------------------------------------------------------------------

        */

Route::prefix('class-category-fees')
    ->name('class-category-fees.')
    ->controller(ClassCategoryFeeController::class)
    ->group(function () {

        // List all class category fees
        Route::get('/', 'index')->name('index')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Create
        Route::get('/create', 'create')->name('create')->middleware('role:ADMIN,BRANCH_ADMIN');
        Route::post('/', 'store')->name('store')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Get fees by student class (AJAX)
        Route::get('/by-class/{studentClass}', 'byClass')
            ->name('by-class')->middleware('role:ADMIN,BRANCH_ADMIN');

        // View details
        Route::get('/{id}', 'show')->name('show')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Edit
        Route::get('/{id}/edit', 'edit')->name('edit')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Update
        Route::put('/{id}', 'update')->name('update')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Delete
        Route::delete('/{id}', 'destroy')->name('destroy')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Activate / Deactivate
        Route::patch('/{id}/toggle-active', 'toggleActive')
            ->name('toggle-active')->middleware('role:ADMIN,BRANCH_ADMIN');
    });

/*

        |--------------------------------------------------------------------------

        | Class Category Fee Option

        |--------------------------------------------------------------------------

        */

Route::prefix('class-category-fees/{classCategoryFeeId}/fee-options')
    ->name('class-category-fee-options.')
    ->controller(ClassCategoryFeeOptionController::class)
    ->middleware(['auth', 'role:ADMIN,BRANCH_ADMIN'])
    ->group(function () {

        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');

        Route::get('/{id}/edit', 'edit')->name('edit');
        Route::put('/{id}', 'update')->name('update');
        Route::delete('/{id}', 'destroy')->name('destroy');

        Route::patch('/{id}/restore', 'restore')->name('restore');
        Route::patch('/{id}/set-default', 'setDefault')->name('set-default');
        Route::patch('/{id}/activate', 'activate')->name('activate');
        Route::patch('/{id}/deactivate', 'deactivate')->name('deactivate');
    });

/*

        |--------------------------------------------------------------------------

        | Class Halls

        |--------------------------------------------------------------------------

        */

Route::prefix('class-halls')
    ->name('class-halls.')
    ->controller(ClassHallController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index')->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('/create', 'create')->name('create')->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::post('/', 'store')->name('store')->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('/{classHall}/edit', 'edit')->name('edit')->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::get('/{classHall}', 'show')->name('show')->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::put('/{classHall}', 'update')->name('update')->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::delete('/{classHall}', 'destroy')->name('destroy')->middleware('role:ADMIN,BRANCH_ADMIN');

        Route::patch('/{classHall}/toggle-active', 'toggleActive')
            ->name('toggleActive')->middleware('role:ADMIN,BRANCH_ADMIN');
    });

/*

        |--------------------------------------------------------------------------

        | Class Schedules

        |--------------------------------------------------------------------------

        */

Route::prefix('class-schedules')
    ->name('class-schedules.')
    ->controller(ClassScheduleController::class)
    ->middleware('auth')
    ->group(function () {

        // Viewing: staff and teachers
        Route::middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/today', 'todayClasses')->name('todayClasses');

            Route::get('/category-schedules', 'categorySchedules')
                ->name('categorySchedules');
        });

        // A new timetable (day / time / hall) for a branch from a date
        Route::middleware(['user.active', 'role:ADMIN,BRANCH_ADMIN'])
            ->controller(\App\Http\Controllers\Web\ClassSchedule\TimetableChangeController::class)
            ->group(function () {
                Route::get('/timetable', 'index')->name('timetable');
                Route::post('/timetable', 'store')->name('timetable.store');
            });

        // Changing schedules: staff only (same as the staff API)
        Route::middleware('role:ADMIN,BRANCH_ADMIN,USER')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');

            // Bulk schedule management
            Route::get('/bulk-edit', 'bulkEdit')->name('bulkEdit');

            Route::get('/patterns/{pattern}/edit', 'editBulkSchedule')
                ->name('editBulkSchedule');

            Route::put('/patterns/{pattern}', 'updateBulkSchedule')
                ->name('updateBulkSchedule');

            // Schedule status actions
            Route::patch('/{classSchedule}/toggle-active', 'toggleActive')
                ->name('toggleActive');

            Route::patch('/{classSchedule}/cancel', 'cancel')
                ->name('cancel');

            Route::patch('/{classSchedule}/status', 'statusUpdate')
                ->name('statusUpdate');

            Route::get('/{classSchedule}/edit', 'edit')->name('edit');
            Route::put('/{classSchedule}', 'update')->name('update');
            Route::delete('/{classSchedule}', 'destroy')->name('destroy');
        });

        // Last, so /create, /today ... are not taken as a schedule id
        Route::get('/{classSchedule}', 'show')
            ->name('show')
            ->middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER');
    });

/*
|--------------------------------------------------------------------------
| Student Class Enrollment Routes
|--------------------------------------------------------------------------
*/

Route::prefix('student-class-enrollments')
    ->name('student-class-enrollments.')
    ->controller(StudentClassEnrollmentController::class)
    ->group(function () {

        /*
        |------------------------------------------------------------------
        | Index — view only (all authenticated users)
        |------------------------------------------------------------------
        */
        Route::get('/', 'index')
            ->name('index')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER');

        /*
        |------------------------------------------------------------------
        | Create + Store — Admin only
        |------------------------------------------------------------------
        */
        Route::get('/create', 'create')
            ->name('create')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN');

        Route::post('/', 'store')
            ->name('store')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN');

        /*
        |------------------------------------------------------------------
        | Quick enroll: one student, many classes — Admin only
        |------------------------------------------------------------------
        */
        Route::controller(\App\Http\Controllers\Web\StudentClassEnrollment\QuickEnrollController::class)
            ->prefix('quick')
            ->name('quick.')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN')
            ->group(function () {
                Route::get('/', 'page')->name('page');
                Route::get('/student/{student}', 'student')->whereNumber('student')->name('student');
                Route::get('/classes', 'classes')->name('classes');
                Route::post('/', 'store')->name('store');
            });

        /*
        |------------------------------------------------------------------
        | Category-wise Students List — all users
        |------------------------------------------------------------------
        */
        Route::get(
            '/classes/{studentClass}/categories/{classCategory}/students',
            'categoryStudents'
        )->name('category-students')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER');

        /*
        |------------------------------------------------------------------
        | PDF Export — all users
        |------------------------------------------------------------------
        */
        Route::get(
            '/classes/{studentClass}/categories/{classCategory}/students/pdf',
            'categoryStudentsPdf'
        )->name('category-students.pdf')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER');

        /*
        |------------------------------------------------------------------
        | Excel Export — all users
        |------------------------------------------------------------------
        */
        Route::get(
            '/classes/{studentClass}/categories/{classCategory}/students/excel',
            'categoryStudentsExcel'
        )->name('category-students.excel')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER');

        /*
        |------------------------------------------------------------------
        | Category-wise Payment Students — all users
        |------------------------------------------------------------------
        */
        Route::get(
            '/classes/{class}/categories/{classCategoryFee}/payments/{year}/{month}',
            'classCategoryWisePaymentStudent'
        )->name('category-wise-payment')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER');

        /*
        |------------------------------------------------------------------
        | Restore — Admin only (must be BEFORE /{id} route)
        |------------------------------------------------------------------
        */
        Route::post('/{id}/restore', 'restore')
            ->name('restore')
            ->whereNumber('id')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN');

        /*
        |------------------------------------------------------------------
        | Show — all users
        |------------------------------------------------------------------
        */
        Route::get('/{studentClassEnrollment}', 'show')
            ->name('show')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER');

        /*
        |------------------------------------------------------------------
        | Edit — Admin only
        |------------------------------------------------------------------
        */
        Route::get('/{studentClassEnrollment}/edit', 'edit')
            ->name('edit')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN');

        /*
        |------------------------------------------------------------------
        | Update — Admin only
        |------------------------------------------------------------------
        */
        Route::put('/{studentClassEnrollment}', 'update')
            ->name('update')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN');

        /*
        |------------------------------------------------------------------
        | Delete — Admin only
        |------------------------------------------------------------------
        */
        Route::delete('/{studentClassEnrollment}', 'destroy')
            ->name('destroy')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN');

        /*
        |------------------------------------------------------------------
        | Toggle Active — Admin only
        |------------------------------------------------------------------
        */
        Route::patch('/{studentClassEnrollment}/toggle-active', 'toggleActive')
            ->name('toggle-active')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN');

        /*
        |------------------------------------------------------------------
        | Leave — all users
        |------------------------------------------------------------------
        */
        Route::patch('/{studentClassEnrollment}/leave', 'leave')
            ->name('leave')
            ->middleware('role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER');
    });

/*

        |--------------------------------------------------------------------------

        | Organizer Management

        |--------------------------------------------------------------------------

        */
Route::prefix('organizers')
    ->name('organizers.')
    ->controller(OrganizerController::class)
    ->group(function () {

        // Organizer list
        Route::get('/', 'index')->name('index')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Create organizer
        Route::get('/create', 'create')->name('create')->middleware('role:ADMIN,BRANCH_ADMIN');
        Route::post('/', 'store')->name('store')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Export routes (dynamic routes වලට කලින්)
        Route::get('/export/excel', 'exportExcel')->name('exportExcel')->middleware('role:ADMIN,BRANCH_ADMIN');
        Route::get('/export/pdf', 'exportPdf')->name('exportPdf')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Organizer details
        Route::get('/{organizer}', 'show')->name('show')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Edit organizer
        Route::get('/{organizer}/edit', 'edit')->name('edit')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Update organizer
        Route::put('/{organizer}', 'update')->name('update')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Delete organizer
        Route::delete('/{organizer}', 'destroy')->name('destroy')->middleware('role:ADMIN,BRANCH_ADMIN');

        // Activate / Deactivate organizer
        Route::patch('/{organizer}/toggle-active', 'toggleActive')
            ->name('toggleActive')->middleware('role:ADMIN,BRANCH_ADMIN');
    });

/*
        |--------------------------------------------------------------------------

        | Dashboard

        |--------------------------------------------------------------------------
        */
Route::middleware([
    'auth',
    'user.active',
    'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER',
])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');
});

/*
|--------------------------------------------------------------------------
| Branch Management (Admin Folder එකෙන් පිටත)
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth',
    'user.active',
    'role:SUPER_ADMIN,ADMIN',
])->prefix('branches')
    ->name('branches.')
    ->controller(BranchController::class)
    ->group(function () {

        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{branch}', 'show')->name('show');
        Route::get('/{branch}/edit', 'edit')->name('edit');
        Route::put('/{branch}', 'update')->name('update');
        Route::patch('/{branch}/activate', 'activate')->name('activate');
        Route::patch('/{branch}/deactivate', 'deactivate')->name('deactivate');
        Route::patch('/{branch}/restore', 'restore')->name('restore');
        Route::delete('/{branch}', 'destroy')->name('destroy');
    });


/*
|--------------------------------------------------------------------------
| Web Payment Routes
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| NexoraLMS (feature lms, Admin): open this institute's online classes site
|--------------------------------------------------------------------------
*/
Route::get('/lms', \App\Http\Controllers\Lms\OpenLmsController::class)
    ->middleware(['auth', 'user.active', 'feature:lms', 'role:ADMIN'])
    ->name('lms.open');

// Online Payments (LMS): the month's online money, read live from the LMS
Route::get('/lms/online-payments', \App\Http\Controllers\Lms\OnlinePaymentsController::class)
    ->middleware(['auth', 'user.active', 'feature:lms', 'role:ADMIN', 'throttle:60,1'])
    ->name('lms.online-payments');

/*
|--------------------------------------------------------------------------
| Bulk SMS (feature bulk_sms, Admin): one message to guardians, with the cost
|--------------------------------------------------------------------------
*/
Route::prefix('bulk-sms')
    ->name('bulk-sms.')
    ->controller(\App\Http\Controllers\Web\BulkSms\BulkSmsController::class)
    ->middleware(['auth', 'user.active', 'feature:bulk_sms', 'role:ADMIN'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/preview', 'preview')->name('preview');
        Route::get('/balance', 'balance')->name('balance');
        Route::get('/history', 'history')->name('history');
        Route::post('/test', 'test')->middleware('throttle:10,1')->name('test');
        Route::post('/send', 'send')->middleware('throttle:5,1')->name('send');
    });

/*
|--------------------------------------------------------------------------
| System Health (Super Admin): checks, backups, report email
|--------------------------------------------------------------------------
*/
Route::prefix('system-health')
    ->name('system-health.')
    ->controller(\App\Http\Controllers\Web\System\SystemHealthController::class)
    ->middleware(['auth', 'user.active', 'role:SUPER_ADMIN'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/send', 'send')->middleware('throttle:5,1')->name('send');
    });

/*
|--------------------------------------------------------------------------
| Nexora Monitor (monitor site only: edu.nexorait.lk/nexora-monitor)
|--------------------------------------------------------------------------
| Every institute on one page. Its own password (NEXORA_MONITOR_PASSWORD),
| not a user login. Not set up = 404.
*/
Route::prefix('nexora-monitor')
    ->name('nexora-monitor.')
    ->controller(\App\Http\Controllers\Web\System\NexoraMonitorController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/login', 'login')->middleware('throttle:5,1')->name('login');
        Route::post('/logout', 'logout')->name('logout');
        Route::post('/send', 'send')->middleware('throttle:5,1')->name('send');
    });

// Nexora Monitor > Banners: festival / new feature banners for the dashboards
// of every institute (same monitor password)
Route::prefix('nexora-monitor/banners')
    ->name('nexora-monitor.banners.')
    ->controller(\App\Http\Controllers\Web\System\NexoraBannersController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{banner}', 'update')->whereNumber('banner')->name('update');
        Route::post('/{banner}/toggle', 'toggle')->whereNumber('banner')->name('toggle');
        Route::delete('/{banner}', 'destroy')->whereNumber('banner')->name('destroy');
    });

/*
|--------------------------------------------------------------------------
| Student Display (a tablet facing the student, beside the cashier)
|--------------------------------------------------------------------------
| Shows the student this user scans / pays (staff app or web).
*/
Route::prefix('display')
    ->name('student-display.')
    ->controller(\App\Http\Controllers\Web\StudentDisplay\StudentDisplayController::class)
    ->middleware(['auth', 'user.active', 'role:ADMIN,BRANCH_ADMIN,USER'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/feed', 'feed')->name('feed');
    });

Route::prefix('new-payment')
    ->name('new-payment.')
    ->controller(PaymentController::class)
    ->middleware(['auth', 'user.active', 'role:ADMIN,BRANCH_ADMIN,USER'])
    ->group(function () {

        // A promoted class's previous class: skip all its months to pay / Undo
        Route::post('/previous-class/{enrollment}/skip', [\App\Http\Controllers\Web\Payment\PromotedClassSkipController::class, 'skip'])
            ->whereNumber('enrollment')->name('previous-class.skip');
        Route::delete('/previous-class/skip/{skip}', [\App\Http\Controllers\Web\Payment\PromotedClassSkipController::class, 'undo'])
            ->whereNumber('skip')->name('previous-class.undo');

        // Show New Payment page
        Route::get('/', 'index')
            ->name('index');

        // Read student payment information (POST + CSRF)
        Route::post('read', 'read')
            ->middleware('display.push:scan')
            ->name('read');

        // Store one payment
        Route::post('pay', 'pay')
            ->middleware('display.push:payment')
            ->name('pay');

        // Store multiple payments
        Route::post('bulk-pay', 'bulkPay')
            ->middleware('display.push:payment')
            ->name('bulk-pay');

        // One class + month: attendance, fee after Payment Rules, tute
        Route::post('month-info', 'monthInfo')
            ->name('month-info');
    });

/*
|--------------------------------------------------------------------------
| Payments History (class fee payments)
|--------------------------------------------------------------------------
| List, details, receipt reprint and delete (soft delete with a reason).
| (old: admin/payments/today-receipt + mobile API delete)
*/
Route::prefix('payments')
    ->name('payments.')
    ->controller(PaymentHistoryController::class)
    ->middleware(['auth', 'user.active', 'role:ADMIN,BRANCH_ADMIN,USER'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export/{format}', 'export')
            ->where('format', 'excel|pdf')
            ->name('export');
        Route::get('/{payment}', 'show')->where('payment', '[0-9]+')->name('show');
        Route::get('/{payment}/receipt', 'receipt')->where('payment', '[0-9]+')->name('receipt');
        Route::delete('/{payment}', 'destroy')
            ->where('payment', '[0-9]+')
            ->middleware('throttle:30,1')
            ->name('destroy');
    });

/*
|--------------------------------------------------------------------------
| Receipts
|--------------------------------------------------------------------------
|
| URL  : /receipts
| Name : receipts.*
|
*/

Route::prefix('offline-sync')
    ->name('offline-sync.')
    ->controller(\App\Http\Controllers\Web\OfflineSync\OfflineSyncController::class)
    ->middleware([
        'auth',
        'user.active',
        'role:ADMIN,BRANCH_ADMIN',
    ])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{item}/reviewed', 'reviewed')->name('reviewed');
    });

Route::prefix('receipts')
    ->name('receipts.')
    ->controller(ReceiptController::class)
    ->middleware([
        'auth',
        'user.active',
        'role:ADMIN,BRANCH_ADMIN,USER',
    ])
    ->group(function () {

        Route::get('/', 'index')->name('index');

        Route::get('/export/excel', 'exportExcel')->name('export.excel');

        Route::get('/export/pdf', 'exportPdf')->name('export.pdf');
    });

/*
|--------------------------------------------------------------------------
| Admissions (admission types)
|--------------------------------------------------------------------------
|
| URL  : admissions
| Name : admissions.*  (used by controllers, views and sidebar)
|
*/

Route::prefix('admissions')
    ->name('admissions.')
    ->controller(AdmissionController::class)
    ->middleware([
        'auth',
        'user.active',
        'role:ADMIN,BRANCH_ADMIN,USER',
    ])
    ->group(function () {

        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');

        Route::get('/{admission}', 'show')->name('show');
        Route::get('/{admission}/edit', 'edit')->name('edit');
        Route::match(['put', 'patch'], '/{admission}', 'update')->name('update');
        Route::delete('/{admission}', 'destroy')->name('destroy');
    });

/*
|--------------------------------------------------------------------------
| Admission Payments
|--------------------------------------------------------------------------
|
| URL  : admission-payments
| Name : admission-payments.*
|
*/

Route::prefix('admission-payments')
    ->name('admission-payments.')
    ->controller(AdmissionPaymentController::class)
    ->middleware([
        'auth',
        'user.active',
        'role:ADMIN,BRANCH_ADMIN,USER',
    ])
    ->group(function () {

        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');

        Route::get('/{admissionPayment}', 'show')->name('show');
        Route::get('/{admissionPayment}/edit', 'edit')->name('edit');
        Route::match(['put', 'patch'], '/{admissionPayment}', 'update')->name('update');
        Route::delete('/{admissionPayment}', 'destroy')->name('destroy');
    });

Route::prefix('new-attendance')
    ->name('new-attendance.')
    ->controller(AttendanceController::class)
    ->middleware([
        'auth',
        'user.active',
        'role:ADMIN,BRANCH_ADMIN,USER',
    ])
    ->group(function () {

        Route::get('/', 'index')
            ->name('index');

        Route::post('/scan', 'scan')
            ->middleware('display.push:attendance')
            ->name('scan');
    });

Route::prefix('new-attendance')
    ->name('new-attendance.')
    ->controller(AttendanceController::class)
    ->middleware([
        'auth',
        'user.active',
        'role:ADMIN,BRANCH_ADMIN,USER',
    ])
    ->group(function () {

        Route::get('/', 'index')
            ->name('index');

        Route::post('/scan', 'scan')
            ->middleware('display.push:attendance')
            ->name('scan');
    });

/*
|--------------------------------------------------------------------------
| Cash closing (feature "cash_closing"): each cashier's drawer
|--------------------------------------------------------------------------
*/

Route::prefix('cash-closing')
    ->name('cash-closing.')
    ->controller(CashClosingController::class)
    ->middleware(['auth', 'user.active', 'feature:cash_closing', 'role:ADMIN,BRANCH_ADMIN,USER'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/open', 'open')->name('open');
        Route::post('/{session}/close', 'close')->where('session', '[0-9]+')->name('close');
        Route::get('/sessions/{session}', 'show')->where('session', '[0-9]+')->name('show');

        Route::get('/sessions', 'sessions')->middleware('role:ADMIN,BRANCH_ADMIN')->name('sessions');
        Route::post('/sessions/{session}/receive', 'receive')->where('session', '[0-9]+')
            ->middleware('role:ADMIN,BRANCH_ADMIN')->name('receive');
        Route::post('/sessions/{session}/reopen', 'reopen')->where('session', '[0-9]+')
            ->middleware('role:ADMIN')->name('reopen');
    });

/*
|--------------------------------------------------------------------------
| Teacher Salaries
|--------------------------------------------------------------------------
| Branch is passed as ?branch_id= on GET pages and as a hidden field on forms.
| When it is missing, the first branch of the teacher the user can access is used.
*/

Route::prefix('teacher-salaries')
    ->name('teacher-salaries.')
    ->controller(TeacherSalaryController::class)
    ->middleware(['auth', 'user.active', 'role:ADMIN,BRANCH_ADMIN'])
    ->group(function () {

        Route::get('/', 'index')->name('index');

        // Salary day (whole institute): only Admin (and Super Admin)
        Route::post('/salary-day', 'salaryDayUpdate')
            ->middleware('role:ADMIN')
            ->name('salary-day');

        Route::post('/{teacher}/pay', 'teacherSalaryPaid')
            ->where('teacher', '[0-9]+')
            ->name('pay');

        Route::post('/{teacher}/payment', 'teacherPaymentStore')
            ->where('teacher', '[0-9]+')
            ->name('payment.store');

        // Advance / deduction / other records: only Admin (and Super Admin) delete
        Route::delete('/payments/{paymentId}', 'paymentDelete')
            ->where('paymentId', '[0-9]+')
            ->middleware('role:ADMIN')
            ->name('payment-delete');

        Route::get('/{teacher}/{year}/{month}', 'show')
            ->where(['teacher' => '[0-9]+', 'year' => '[0-9]{4}', 'month' => '[0-9]{1,2}'])
            ->name('show');

        Route::get('/{teacher}/{year}/{month}/slip', 'printSalarySlip')
            ->where(['teacher' => '[0-9]+', 'year' => '[0-9]{4}', 'month' => '[0-9]{1,2}'])
            ->name('slip');

        // Email the paid salary slip + student payments PDF to the teacher
        Route::post('/{teacher}/{year}/{month}/email-slip', 'emailSlip')
            ->where(['teacher' => '[0-9]+', 'year' => '[0-9]{4}', 'month' => '[0-9]{1,2}'])
            ->name('email-slip');

        Route::get('/{teacher}/{year}/{month}/details', 'paymentDetailsView')
            ->where(['teacher' => '[0-9]+', 'year' => '[0-9]{4}', 'month' => '[0-9]{1,2}'])
            ->name('payment-details');

        Route::get('/{teacher}/{year}/{month}/summary', 'teacherPaymentAndClassSummery')
            ->where(['teacher' => '[0-9]+', 'year' => '[0-9]{4}', 'month' => '[0-9]{1,2}'])
            ->name('payment-summary');
    });

/*
|--------------------------------------------------------------------------
| Auto-disabled students (nightly job: no attendance for 2 months)
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| App Feedback (Super Admin): sent from the staff app, also emailed to Nexora
|--------------------------------------------------------------------------
*/

Route::prefix('app-feedback')
    ->name('app-feedback.')
    ->controller(\App\Http\Controllers\Web\AppFeedback\AppFeedbackController::class)
    ->middleware(['auth', 'user.active', 'role:SUPER_ADMIN'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::patch('/{appFeedback}', 'update')->whereNumber('appFeedback')->name('update');
    });

/*
|--------------------------------------------------------------------------
| Disabled Students: every disabled student (auto / batch closed / manual),
| enable again. All staff, own branches.
|--------------------------------------------------------------------------
*/

Route::prefix('disabled-students')
    ->name('disabled-students.')
    ->controller(\App\Http\Controllers\Web\Student\DisabledStudentController::class)
    ->middleware(['auth', 'user.active', 'role:SUPER_ADMIN,ADMIN,BRANCH_ADMIN,USER,TEACHER'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/enable', 'enable')->name('enable');
    });

Route::prefix('auto-disabled-students')
    ->name('auto-disabled-students.')
    ->controller(AutoDisabledStudentController::class)
    ->middleware(['auth', 'user.active', 'role:ADMIN,BRANCH_ADMIN,USER'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/pdf', 'pdf')->name('pdf');
        Route::post('/{record}/reactivate', 'reactivate')->where('record', '[0-9]+')->name('reactivate');
        Route::post('/settings', 'settings')->name('settings');
    });

/*
|--------------------------------------------------------------------------
| Teacher Welfare (feature "welfare"): from teacher salaries, per branch fund
|--------------------------------------------------------------------------
*/

Route::prefix('welfare')
    ->name('welfare.')
    ->controller(WelfareController::class)
    ->middleware(['auth', 'user.active', 'feature:welfare', 'role:ADMIN,BRANCH_ADMIN'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/amounts', 'saveAmounts')->name('amounts');
        Route::post('/deduct', 'deduct')->name('deduct');
        Route::delete('/deductions/{deduction}', 'cancelDeduction')->where('deduction', '[0-9]+')->name('deductions.cancel');

        Route::get('/fund', 'fund')->name('fund');
        Route::get('/fund/pdf', 'fundPdf')->name('fund.pdf');
        Route::post('/fund/expenses', 'storeExpense')->name('expenses.store');
        Route::delete('/fund/expenses/{expense}', 'cancelExpense')->where('expense', '[0-9]+')->name('expenses.cancel');
    });

/*
|--------------------------------------------------------------------------
| Monthly Reports
|--------------------------------------------------------------------------
| {basis}: fee-month = by payments.payment_month
|          paid-date = by payments.paid_at (collection date)
*/

Route::prefix('monthly-report')
    ->name('monthly-report.')
    ->controller(MonthlyReportController::class)
    ->middleware(['auth', 'user.active'])
    ->group(function () {

        Route::middleware('role:ADMIN,BRANCH_ADMIN,USER')->group(function () {

            Route::get('/', 'index')->name('index');

            Route::get('/teacher-salary/excel', 'teacherSalaryExcel')
                ->name('teacher-salary.excel');

            Route::get('/teacher-salary/pdf', 'teacherSalaryPdf')
                ->name('teacher-salary.pdf');

            Route::get('/teacher-expenses/{format}', 'teacherExpenseExport')
                ->where('format', 'excel|pdf')
                ->name('teacher-expense.export');
        });

        Route::middleware('role:ADMIN,BRANCH_ADMIN,USER,TEACHER')->group(function () {

            Route::get('/student-payments/{basis}/excel', 'studentPaymentExcel')
                ->where('basis', 'fee-month|paid-date')
                ->name('student-payments.excel');

            Route::get('/student-payments/{basis}/pdf', 'studentPaymentPdf')
                ->where('basis', 'fee-month|paid-date')
                ->name('student-payments.pdf');
        });
    });

/*
|--------------------------------------------------------------------------
| Payment Reports
|--------------------------------------------------------------------------
| All payment reports use App\Services\Web\Report\PaymentReportQuery,
| so totals are the same on every report.
*/

Route::prefix('reports')
    ->name('reports.')
    ->middleware(['auth', 'user.active'])
    ->group(function () {

        // Attendance marked by scanning the ID card vs typing the Student ID
        Route::get('/manual-attendance', [\App\Http\Controllers\Web\Report\ManualAttendanceReportController::class, 'index'])
            ->middleware('role:ADMIN,BRANCH_ADMIN,USER')
            ->name('manual-attendance.index');

        // Daily / date-range collection (old: admin/daily-report)
        Route::controller(DailyCollectionReportController::class)
            ->prefix('daily-collection')
            ->name('daily-collection.')
            ->middleware('role:ADMIN,BRANCH_ADMIN,USER')
            ->group(function () {
                Route::get('/{tab?}', 'index')
                    ->where('tab', 'summary|branches|students|admissions|fee-split|expenses')
                    ->name('index');

                Route::get('/{tab}/export/{format}', 'export')
                    ->where(['tab' => 'summary|branches|students|admissions|fee-split|expenses', 'format' => 'excel|pdf'])
                    ->name('export');
            });

                // Branch-wise income, expenses and net for a date range
        Route::controller(BranchCollectionReportController::class)
            ->prefix('branch-collection')
            ->name('branch-collection.')
            ->middleware('role:ADMIN,BRANCH_ADMIN')
            ->group(function () {
                Route::get('/', 'index')->name('index');

                Route::get('/export/{format}', 'export')
                    ->where('format', 'excel|pdf')
                    ->name('export');
            });

                // Annual report: 12 months of income, expenses and net for a year
        Route::controller(AnnualReportController::class)
            ->prefix('annual')
            ->name('annual.')
            ->middleware('role:ADMIN,BRANCH_ADMIN')
            ->group(function () {
                Route::get('/', 'index')->name('index');

                Route::get('/export/{format}', 'export')
                    ->where('format', 'excel|pdf')
                    ->name('export');
            });

        // One teacher's class fee collection (old: admin/teacher-report)
        Route::controller(TeacherCollectionReportController::class)
            ->prefix('teacher-collection')
            ->name('teacher-collection.')
            ->middleware('role:ADMIN,BRANCH_ADMIN,USER')
            ->group(function () {
                Route::get('/', 'index')->name('index');

                Route::get('/export/{format}', 'export')
                    ->where('format', 'excel|pdf')
                    ->name('export');
            });

        // Institute income / expenses / net (old: admin/institute-reports + admin/institute-income)
        Route::controller(InstituteIncomeReportController::class)
            ->prefix('institute-income')
            ->name('institute-income.')
            // branch admins see their own branches (PaymentReportQuery::filter)
            ->middleware('role:ADMIN,BRANCH_ADMIN')
            ->group(function () {
                // Dashboard chart (JSON)
                Route::get('/yearly', 'yearly')->name('yearly');
                Route::get('/{tab?}', 'index')
                    ->where('tab', 'summary|classes|teachers|organizers|hall-fees|courses|extra-income|expenses')
                    ->name('index');
                Route::get('/{tab}/export/{format}', 'export')
                    ->where(['tab' => 'summary|classes|teachers|organizers|hall-fees|courses|extra-income|expenses', 'format' => 'excel|pdf'])
                    ->name('export');
            });

        // Monthly expected vs collected (old: admin/payment-collection-report)
        Route::controller(MonthlyCollectionReportController::class)
            ->prefix('monthly-collection')
            ->name('monthly-collection.')
            ->middleware('role:ADMIN')
            ->group(function () {
                Route::get('/', 'index')->name('index');

                Route::get('/export/{format}', 'export')
                    ->where('format', 'excel|pdf')
                    ->name('export');
            });
    });

/*
|--------------------------------------------------------------------------
| Payment Reminder
|--------------------------------------------------------------------------
| Unpaid students of a class + category for a fee month, SMS / app reminders.
| (old: admin/payment-reminder)
*/
Route::prefix('payment-reminder')
    ->name('payment-reminder.')
    ->controller(PaymentReminderController::class)
    ->middleware(['auth', 'user.active', 'role:ADMIN,BRANCH_ADMIN,USER'])
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/send', 'send')
            ->middleware('throttle:20,1')
            ->name('send');
        Route::get('/export/{format}', 'export')
            ->where('format', 'excel|pdf')
            ->name('export');
    });


/*
|--------------------------------------------------------------------------
| Close Batch (grade): end of a batch, e.g. 2026 A/L after the exam
|--------------------------------------------------------------------------
| Admin only: changes classes and students of every branch.
*/

Route::prefix('close-grade')
    ->name('close-grade.')
    ->middleware(['auth', 'user.active', 'role:ADMIN'])
    ->controller(CloseGradeController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{closure}', 'show')->whereNumber('closure')->name('show');
        Route::post('/{closure}/undo', 'undo')->whereNumber('closure')->name('undo');
    });


/*
|--------------------------------------------------------------------------
| Promote Class: e.g. "Aa class - Grade 9" goes on as "Grade 10"
|--------------------------------------------------------------------------
*/

// Stopped Classes: stopped after N cancelled class days in a row
Route::prefix('stopped-classes')
    ->name('stopped-classes.')
    ->middleware(['auth', 'user.active', 'role:ADMIN,BRANCH_ADMIN'])
    ->controller(\App\Http\Controllers\Web\ClassAutoStop\StoppedClassesController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/settings', 'settings')->name('settings');
        Route::post('/{stop}/reactivate', 'reactivate')->whereNumber('stop')->name('reactivate');
    });

Route::prefix('class-promotions')
    ->name('class-promotions.')
    // Branch Admin: the classes of their own branches
    ->middleware(['auth', 'user.active', 'role:ADMIN,BRANCH_ADMIN'])
    ->controller(ClassPromotionController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{promotion}', 'show')->whereNumber('promotion')->name('show');
        Route::post('/{promotion}/undo', 'undo')->whereNumber('promotion')->name('undo');
    });


// Courses (feature "courses")
require __DIR__ . '/courses.php';


/*
|--------------------------------------------------------------------------
| Staff app setup QR
|--------------------------------------------------------------------------
| Admin page with the QR the staff app scans on first start.
| /app-setup (no login) is what a phone camera opens: a help page only.
*/

Route::prefix('app-setup-qr')
    ->name('app-setup.')
    ->middleware(['auth', 'user.active', 'role:ADMIN'])
    ->controller(AppSetupController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/regenerate', 'regenerate')->name('regenerate');
    });

Route::get('/app-setup', [AppSetupController::class, 'help'])
    ->middleware('throttle:60,1')
    ->name('app-setup.help');


// Privacy policy (public): the Play Store privacy policy URL of the staff app
Route::view('/privacy-policy', 'legal.privacy-policy')
    ->middleware('throttle:60,1')
    ->name('privacy-policy');


/*
|--------------------------------------------------------------------------
| Payment Rules (Super Admin)
|--------------------------------------------------------------------------
| Per-institute fee options: custom amount, attendance-based fee, tute with
| payment. All off by default.
*/

Route::prefix('payment-rules')
    ->name('payment-rules.')
    ->middleware(['auth', 'user.active', 'role:SUPER_ADMIN'])
    ->controller(PaymentRulesController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
    });

/*
|--------------------------------------------------------------------------
| Student ID (Super Admin): the letters at the start of a new student's ID.
|--------------------------------------------------------------------------
*/

Route::prefix('student-id-format')
    ->name('student-id-format.')
    ->middleware(['auth', 'user.active', 'role:SUPER_ADMIN'])
    ->controller(\App\Http\Controllers\Web\StudentIdSettings\StudentIdSettingsController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
    });

/*
|--------------------------------------------------------------------------
| Card Designer (Super Admin): ID card layouts of this institute.
| Temporary mode: student card + temporary card. Permanent mode: the
| pre-printed card stock, one design per branch (php artisan nexora:card-mode).
|--------------------------------------------------------------------------
*/

Route::prefix('card-designer')
    ->name('card-designer.')
    // both card modes: the controller shows only this mode's designs
    ->middleware(['auth', 'user.active', 'role:SUPER_ADMIN'])
    ->controller(CardDesignerController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/{type}', 'update')->name('update');
        Route::delete('/{type}', 'reset')->name('reset');
    });
