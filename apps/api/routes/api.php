<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
| API routes loaded by the RouteServiceProvider within the "api" middleware group.
*/

Route::prefix('v1')->group(function () {
    Route::post('auth/register', [\App\Domain\Auth\AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('auth/login', [\App\Domain\Auth\AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('auth/logout', [\App\Domain\Auth\AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::get('auth/me', [\App\Domain\Auth\AuthController::class, 'me'])->middleware('auth:sanctum');
    Route::get('auth/profile', [\App\Domain\Auth\AuthController::class, 'getProfile'])->middleware('auth:sanctum');
    Route::put('auth/profile', [\App\Domain\Auth\AuthController::class, 'updateProfile'])->middleware('auth:sanctum');
    Route::get('auth/branch-change-requests', [\App\Domain\Auth\BranchChangeRequestController::class, 'index'])->middleware('auth:sanctum');
    Route::post('auth/branch-change-requests', [\App\Domain\Auth\BranchChangeRequestController::class, 'store'])->middleware('auth:sanctum');
    Route::post('auth/change-password', [\App\Domain\Auth\AuthController::class, 'changePassword'])->middleware('auth:sanctum');
    Route::post('auth/profile/upload-house-photo', [\App\Domain\Auth\AuthController::class, 'uploadHousePhoto'])->middleware('auth:sanctum');
    Route::post('auth/avatar', [\App\Domain\Auth\AuthController::class, 'uploadAvatar'])->middleware('auth:sanctum');
    Route::post('auth/otp/request', [\App\Domain\Auth\AuthController::class, 'requestOtp'])->middleware('auth:sanctum');
    Route::post('auth/otp/verify', [\App\Domain\Auth\AuthController::class, 'verifyOtp'])->middleware('auth:sanctum');
    Route::put('auth/mentor/specialization', [\App\Domain\Auth\AuthController::class, 'updateMentorSpecialization'])->middleware('auth:sanctum');
    Route::get('branches', [\App\Domain\Auth\AuthController::class, 'branches']);
    Route::get('branches/{id}', [\App\Domain\Auth\AuthController::class, 'branch']);
    Route::get('auth/google', [\App\Domain\Auth\AuthController::class, 'googleRedirect']);
    Route::get('auth/google/callback', [\App\Domain\Auth\AuthController::class, 'googleCallback']);

    // Programs
    Route::get('programs', [\App\Domain\Sales\ProgramController::class, 'index']);
    Route::get('programs/tags', [\App\Domain\Sales\ProgramController::class, 'tags']);
    Route::get('programs/{program}', [\App\Domain\Sales\ProgramController::class, 'show']);

    // Orders
    Route::get('orders', [\App\Domain\Sales\OrderController::class, 'index'])->middleware('auth:sanctum');
    Route::get('orders/{order}', [\App\Domain\Sales\OrderController::class, 'show'])->middleware('auth:sanctum');
    Route::post('orders', [\App\Domain\Sales\OrderController::class, 'store'])->middleware('auth:sanctum');
    Route::post('orders/{order}/cancel', [\App\Domain\Sales\OrderController::class, 'cancel'])->middleware('auth:sanctum');
    Route::post('orders/{order}/refund', [\App\Domain\Sales\OrderController::class, 'refund'])->middleware('auth:sanctum');

    // Checkout
    Route::get('checkout/config', [\App\Domain\Sales\CheckoutController::class, 'config']);
    Route::post('checkout/validate-voucher', [\App\Domain\Sales\CheckoutController::class, 'validateVoucher']);

    // Payments
    Route::post('payments/webhook', [\App\Domain\Sales\PaymentWebhookController::class, 'handle']);
    Route::post('payments/duitku/webhook', [\App\Domain\Sales\DuitkuWebhookController::class, 'handle']);
    Route::post('payments/midtrans/webhook', [\App\Domain\Sales\MidtransWebhookController::class, 'handle']);

    // Access acquisition
    Route::prefix('access')->middleware('auth:sanctum')->group(function () {
        Route::post('free-enrollments', [\App\Domain\Access\FreeEnrollmentController::class, 'store']);
        Route::post('redeem-voucher', [\App\Domain\Access\CodeRedemptionController::class, 'voucher']);
        Route::post('redeem-enrollment-code', [\App\Domain\Access\CodeRedemptionController::class, 'enrollment']);
    });

    // Wallets (Student & Mentor)
    Route::prefix('wallet')->middleware('auth:sanctum')->group(function () {
        Route::get('me', [\App\Domain\Finance\WalletController::class, 'me']);
        Route::get('transactions/{id}', [\App\Domain\Finance\WalletController::class, 'transactionDetail']);
        Route::get('withdrawal-channels', [\App\Domain\Finance\WalletController::class, 'withdrawalChannels']);
        Route::put('withdrawal-channel', [\App\Domain\Finance\WalletController::class, 'saveWithdrawalChannel']);
        Route::post('pin', [\App\Domain\Finance\WalletController::class, 'setPin']);
        Route::post('pay-order', [\App\Domain\Finance\WalletController::class, 'payOrder']);
        Route::post('withdraw', [\App\Domain\Finance\WalletController::class, 'withdraw']);
    });

    Route::prefix('workspace')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [\App\Domain\Workspace\WorkspaceController::class, 'index']);
        Route::get('accesses/{programAccess}', [\App\Domain\Workspace\WorkspaceController::class, 'show']);
        Route::post('accesses/{programAccess}/archive', [\App\Domain\Workspace\WorkspaceController::class, 'archive']);
        Route::post('accesses/{programAccess}/restore', [\App\Domain\Workspace\WorkspaceController::class, 'restore']);
        Route::get('accesses/{programAccess}/curriculum', \App\Domain\Workspace\WorkspaceCurriculumController::class);
        Route::get('accesses/{programAccess}/components/{programComponent}/contents', [\App\Domain\Workspace\WorkspaceComponentContentController::class, 'index']);
        Route::post('accesses/{programAccess}/components/{programComponent}/contents/{content}/submissions', [\App\Domain\Workspace\WorkspaceComponentContentController::class, 'submit']);
        Route::post('accesses/{programAccess}/lessons/{lesson}/complete', [\App\Domain\Workspace\WorkspaceActivityController::class, 'completeLesson']);
        Route::get('accesses/{programAccess}/media-assets/{mediaAsset}', [\App\Domain\Workspace\WorkspaceMediaController::class, 'show']);
        Route::post('accesses/{programAccess}/sessions/{session}/mentor-reservations', [\App\Domain\Workspace\WorkspaceMentorReservationController::class, 'store']);
        Route::get('session-updates', [\App\Domain\Workspace\WorkspaceSessionUpdateController::class, 'index']);
        Route::post('session-updates/{sessionUpdate}/acknowledge', [\App\Domain\Workspace\WorkspaceSessionUpdateController::class, 'acknowledge']);
        Route::get('schedule-preferences', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'preferences']);
        Route::put('schedule-preferences', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'updatePreferences']);
        Route::get('schedule-note', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'note']);
        Route::put('schedule-note', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'updateNote']);
        Route::get('schedule-quotas', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'quotas']);
        Route::get('available-mentor-slots', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'availableMentorSlots']);
        Route::get('booking-requests', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'bookingRequests']);
        Route::post('booking-requests', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'createBookingRequest']);
        Route::post('booking-requests/{id}/cancel', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'cancelBookingRequest']);
    });

    // Mentor Application Public Form
    Route::post('mentor-applications', [\App\Domain\Learning\MentorApplicationController::class, 'apply']);

    // Mentor Operations (A-Teams Workspace)
    Route::prefix('mentor')->middleware('auth:sanctum')->group(function () {
        Route::get('schedules', [\App\Domain\Learning\SessionAttendanceController::class, 'mentorSchedules']);
        Route::get('booking-requests', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'mentorRequests'])
            ->middleware('role:mentor_utama');
        Route::post('booking-requests/{id}/respond', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'respondMentor'])
            ->middleware('role:mentor_utama');
        Route::post('booking-requests/{id}/complete', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'completeMentorBooking'])
            ->middleware('role:mentor_utama');
        Route::get('session-logs', [\App\Domain\Learning\SessionAttendanceController::class, 'sessionLogs']);
        Route::get('payslips/{id}', [\App\Domain\Learning\SessionAttendanceController::class, 'digitalPayslip']);
        Route::get('sessions/{session}/attendances', [\App\Domain\Learning\SessionAttendanceController::class, 'index']);
        Route::post('sessions/{session}/attendances', [\App\Domain\Learning\SessionAttendanceController::class, 'recordAttendance']);
        Route::post('sessions/{session}/complete-and-log', [\App\Domain\Learning\SessionAttendanceController::class, 'completeAndLog']);
        Route::get('sessions/{session}/participants', \App\Domain\Learning\MentorSessionParticipantController::class);
    });

    // CBT Layer 1, 2, 4: Master Assessment, Blueprints, Live Proctoring & IRT Analysis
    Route::prefix('assessment')->middleware('auth:sanctum')->group(function () {
        Route::apiResource('contexts', \App\Domain\CBT\AssessmentContextController::class)
            ->only(['index', 'show'])
            ->middleware('permission:assessment-context.view|assessment-context.create|assessment-context.update|assessment-context.delete|manage_learning_content');
        Route::apiResource('contexts', \App\Domain\CBT\AssessmentContextController::class)
            ->only(['store'])
            ->middleware('permission:assessment-context.create|manage_learning_content');
        Route::apiResource('contexts', \App\Domain\CBT\AssessmentContextController::class)
            ->only(['update'])
            ->middleware('permission:assessment-context.update|manage_learning_content');
        Route::apiResource('contexts', \App\Domain\CBT\AssessmentContextController::class)
            ->only(['destroy'])
            ->middleware('permission:assessment-context.delete|manage_learning_content');
        $questionReadPermissions = 'assessment-question.view|assessment-blueprint.view|assessment-blueprint.manage|component-definition.view|manage_learning_content';
        $questionWriteFallback = '|manage_learning_content';
        $blueprintReadPermissions = 'assessment-blueprint.view|component-definition.view|manage_learning_content';
        $blueprintWritePermissions = 'assessment-blueprint.manage|manage_learning_content';

        Route::get('question-banks', [\App\Domain\CBT\QuestionBankController::class, 'index'])
            ->middleware('permission:assessment-question.view|assessment-question.create|assessment-blueprint.view|assessment-blueprint.manage|component-definition.view|manage_learning_content');
        Route::post('question-banks', [\App\Domain\CBT\QuestionBankController::class, 'store'])
            ->middleware('permission:assessment-question.create|manage_learning_content');
        Route::put('question-banks/{id}', [\App\Domain\CBT\QuestionBankController::class, 'update'])
            ->middleware('permission:assessment-question.update|manage_learning_content');
        Route::delete('question-banks/{id}', [\App\Domain\CBT\QuestionBankController::class, 'destroy'])
            ->middleware('permission:assessment-question.delete|manage_learning_content');
        Route::post('question-banks/{id}/restore', [\App\Domain\CBT\QuestionBankController::class, 'restore'])
            ->middleware('permission:assessment-question.delete|manage_learning_content');
        Route::get('questions', [\App\Domain\CBT\QuestionController::class, 'index'])->middleware("permission:{$questionReadPermissions}");
        Route::get('questions/{id}', [\App\Domain\CBT\QuestionController::class, 'show'])->middleware("permission:{$questionReadPermissions}");
        Route::post('questions', [\App\Domain\CBT\QuestionController::class, 'store'])
            ->middleware('permission:assessment-question.create'.$questionWriteFallback);
        Route::put('questions/{id}', [\App\Domain\CBT\QuestionController::class, 'update'])
            ->middleware('permission:assessment-question.update'.$questionWriteFallback);
        Route::patch('questions/{id}', [\App\Domain\CBT\QuestionController::class, 'update'])
            ->middleware('permission:assessment-question.update'.$questionWriteFallback);
        Route::delete('questions/{id}', [\App\Domain\CBT\QuestionController::class, 'destroy'])
            ->middleware('permission:assessment-question.delete'.$questionWriteFallback);
        Route::post('questions/{id}/submit-review', [\App\Domain\CBT\QuestionController::class, 'submitReview'])
            ->middleware('permission:assessment-question.review'.$questionWriteFallback);
        Route::post('questions/{id}/approve', [\App\Domain\CBT\QuestionController::class, 'approve'])
            ->middleware('permission:assessment-question.review'.$questionWriteFallback);
        Route::post('questions/{id}/reject', [\App\Domain\CBT\QuestionController::class, 'reject'])
            ->middleware('permission:assessment-question.review'.$questionWriteFallback);
        Route::post('questions/bulk-review', [\App\Domain\CBT\QuestionController::class, 'bulkReview'])
            ->middleware('permission:assessment-question.review'.$questionWriteFallback);

        Route::get('blueprints', [\App\Domain\CBT\ExamBlueprintController::class, 'index'])->middleware("permission:{$blueprintReadPermissions}");
        Route::post('blueprints', [\App\Domain\CBT\ExamBlueprintController::class, 'store'])->middleware("permission:{$blueprintWritePermissions}");
        Route::get('blueprints/{id}', [\App\Domain\CBT\ExamBlueprintController::class, 'show'])->middleware("permission:{$blueprintReadPermissions}");
        Route::put('blueprints/{id}', [\App\Domain\CBT\ExamBlueprintController::class, 'update'])->middleware("permission:{$blueprintWritePermissions}");
        Route::patch('blueprints/{id}', [\App\Domain\CBT\ExamBlueprintController::class, 'update'])->middleware("permission:{$blueprintWritePermissions}");
        Route::delete('blueprints/{id}', [\App\Domain\CBT\ExamBlueprintController::class, 'destroy'])->middleware("permission:{$blueprintWritePermissions}");

        // Layer 4: Assessment Sessions, Proctor Assignments & Hybrid Roster
        Route::apiResource('sessions', \App\Domain\CBT\AssessmentSessionController::class)
            ->only(['index', 'show'])
            ->middleware('permission:monitor-session.view|monitor-session.manage|manage_global_settings');
        Route::apiResource('sessions', \App\Domain\CBT\AssessmentSessionController::class)
            ->only(['store', 'update', 'destroy'])
            ->middleware('permission:monitor-session.manage|manage_global_settings');
        Route::post('sessions/{id}/proctors', [\App\Domain\CBT\AssessmentSessionController::class, 'assignProctor'])
            ->middleware('permission:monitor-session.manage|manage_global_settings');
        Route::delete('sessions/{id}/proctors/{assignmentId}', [\App\Domain\CBT\AssessmentSessionController::class, 'removeProctor'])
            ->middleware('permission:monitor-session.manage|manage_global_settings');
        Route::post('sessions/{id}/roster/bulk-assign', [\App\Domain\CBT\AssessmentSessionController::class, 'bulkRosterAssign'])
            ->middleware('permission:monitor-session.manage|manage_global_settings');
        Route::get('sessions/{id}/roster', [\App\Domain\CBT\AssessmentSessionController::class, 'roster'])
            ->middleware('permission:monitor-session.view|monitor-session.manage|manage_global_settings');
        Route::post('sessions/{id}/token/generate', [\App\Domain\CBT\AssessmentSessionController::class, 'generateToken'])
            ->middleware('permission:monitor-session.manage|manage_global_settings');
        Route::post('sessions/{id}/check-in', [\App\Domain\CBT\AssessmentSessionController::class, 'checkIn']);

        // Layer 4: Live Proctoring & Fraud Control
        Route::get('proctor/live', [\App\Domain\CBT\LiveProctorController::class, 'liveAttempts'])->middleware('permission:monitor-proctoring.view|monitor-proctoring.control|manage_global_settings');
        Route::post('proctor/tokens/generate', [\App\Domain\CBT\LiveProctorController::class, 'generateToken'])->middleware('permission:monitor-proctoring.control|manage_global_settings');
        Route::get('proctor/tokens/active', [\App\Domain\CBT\LiveProctorController::class, 'activeTokens'])->middleware('permission:monitor-proctoring.view|monitor-proctoring.control|manage_global_settings');
        Route::post('proctor/attempts/{attemptId}/action', [\App\Domain\CBT\LiveProctorController::class, 'attemptAction'])->middleware('permission:monitor-proctoring.control|manage_global_settings');
        Route::get('proctor/incidents', [\App\Domain\CBT\LiveProctorController::class, 'incidents'])->middleware('permission:monitor-proctoring.view|monitor-proctoring.control|manage_global_settings');

        // Layer 4: Dual-Format Reporting & Printable Documents
        Route::get('results/{packageId}/export-csv', [\App\Domain\CBT\AssessmentReportController::class, 'exportResultsCsv'])->middleware('permission:monitor-result.export|monitor-result.view|manage_global_settings');
        Route::get('sessions/{sessionId}/berita-acara', [\App\Domain\CBT\AssessmentReportController::class, 'beritaAcara'])->middleware('permission:monitor-session.view|monitor-result.view|manage_global_settings');
        Route::get('sessions/{sessionId}/kartu-peserta/{userId}', [\App\Domain\CBT\AssessmentReportController::class, 'kartuPeserta'])->middleware('permission:monitor-session.view|monitor-result.view|manage_global_settings');

        // Layer 4: Psychometric Item Analysis & IRT Evaluation
        Route::get('analysis/{packageId}', [\App\Domain\CBT\ItemAnalysisController::class, 'index'])->middleware('permission:monitor-result.view|manage_global_settings');
        Route::post('analysis/{packageId}/calculate', [\App\Domain\CBT\ItemAnalysisController::class, 'calculate'])->middleware('permission:monitor-result.manage|manage_global_settings');
        Route::post('analysis/{packageId}/drop-question', [\App\Domain\CBT\ItemAnalysisController::class, 'dropQuestion'])->middleware('permission:monitor-result.manage|manage_global_settings');
        Route::get('results/{packageId}', [\App\Domain\CBT\ItemAnalysisController::class, 'results'])->middleware('permission:monitor-result.view|manage_global_settings');
    });

    // CBT Packages & Exams
    Route::get('exams/packages', [\App\Domain\CBT\ExamController::class, 'index'])->middleware('auth:sanctum');
    Route::get('exams/packages/{id}', [\App\Domain\CBT\ExamController::class, 'show'])->middleware('auth:sanctum');
    Route::post('exams/start', [\App\Domain\CBT\ExamController::class, 'start'])->middleware('auth:sanctum');
    Route::get('exams/{attempt}/questions', [\App\Domain\CBT\ExamController::class, 'getQuestions'])->middleware('auth:sanctum');
    Route::post('exams/{attempt}/answers', [\App\Domain\CBT\ExamController::class, 'saveAnswer'])->middleware('auth:sanctum');
    Route::post('exams/{attempt}/submit', [\App\Domain\CBT\ExamController::class, 'submit'])->middleware('auth:sanctum');
    Route::get('exams/{attempt}/result', [\App\Domain\CBT\ExamController::class, 'getResult'])->middleware('auth:sanctum');

    // Proctoring
    Route::post('exams/{attempt}/log', [\App\Domain\CBT\ProctorController::class, 'logEvent'])->middleware('auth:sanctum');
    Route::post('exams/{attempt}/heartbeat', [\App\Domain\CBT\ProctorController::class, 'heartbeat'])->middleware('auth:sanctum');

    // CMS
    Route::prefix('cms')->middleware(['auth:sanctum', 'permission:manage_cms_content|publish_cms_content|manage_global_settings'])->group(function () {
        Route::apiResource('posts', \App\Domain\CMS\PostController::class);
        Route::apiResource('pages', \App\Domain\CMS\PageController::class);
    });

    Route::prefix('cms')->middleware(['auth:sanctum', 'permission:manage_landing_layout|manage_global_settings'])->group(function () {
        Route::get('landing-layout', [\App\Domain\CMS\LandingLayoutController::class, 'show']);
        Route::put('landing-layout', [\App\Domain\CMS\LandingLayoutController::class, 'update']);
        Route::post('landing-layout/reset', [\App\Domain\CMS\LandingLayoutController::class, 'reset']);
    });

    // Public Menus
    Route::get('menus', [\App\Domain\System\MenuController::class, 'index']);

    // Public content
    Route::get('public/pages', [\App\Domain\CMS\PublicLandingController::class, 'pages']);
    Route::get('public/pages/{slug}', [\App\Domain\CMS\PublicLandingController::class, 'page']);
    Route::get('public/landing-layout', [\App\Domain\CMS\PublicLandingController::class, 'landingLayout']);

    // Theme & Settings (public for frontend)
    Route::prefix('theme')->group(function () {
        Route::get('palettes/active', [\App\Domain\System\ColorPaletteController::class, 'active']);
    });

    // Admin
    Route::prefix('admin')->middleware(['auth:sanctum'])->group(function () {
        Route::get('component-forum-options', [\App\Domain\Admin\ProgramForumLinkController::class, 'options'])
            ->middleware('permission:component-forum.manage|manage_learning_content|manage_global_settings');
        Route::get('component-forums', [\App\Domain\Admin\ProgramForumLinkController::class, 'index'])
            ->middleware('permission:component-forum.manage|component-definition.view|manage_learning_content|manage_global_settings');
        Route::post('component-forums', [\App\Domain\Admin\ProgramForumLinkController::class, 'store'])
            ->middleware('permission:component-forum.manage|manage_learning_content|manage_global_settings');
        Route::put('component-forums/{id}', [\App\Domain\Admin\ProgramForumLinkController::class, 'update'])
            ->middleware('permission:component-forum.manage|manage_learning_content|manage_global_settings');
        Route::delete('component-forums/{id}', [\App\Domain\Admin\ProgramForumLinkController::class, 'destroy'])
            ->middleware('permission:component-forum.manage|manage_learning_content|manage_global_settings');

        Route::get('payment-accounts', [\App\Domain\Sales\PaymentAccountController::class, 'index'])
            ->middleware('permission:payment-accounts.manage');
        Route::post('payment-accounts', [\App\Domain\Sales\PaymentAccountController::class, 'store'])
            ->middleware('permission:payment-accounts.manage');
        Route::patch('payment-accounts/{paymentAccount}', [\App\Domain\Sales\PaymentAccountController::class, 'update'])
            ->middleware('permission:payment-accounts.manage');
        Route::get('database/metrics', [\App\Domain\System\DatabaseManagerController::class, 'metrics'])
            ->middleware('permission:database-manager.view|database-manager.execute|manage_global_settings');
        Route::post('database/execute', [\App\Domain\System\DatabaseManagerController::class, 'executeAction'])
            ->middleware('permission:database-manager.execute|manage_global_settings');
        Route::get('database/backups', [\App\Domain\System\DatabaseBackupController::class, 'index'])
            ->middleware('permission:database-backup.view|manage_global_settings');
        Route::post('database/backups', [\App\Domain\System\DatabaseBackupController::class, 'create'])
            ->middleware('permission:database-backup.create|manage_global_settings');
        Route::get('database/backups/{backup}/download', [\App\Domain\System\DatabaseBackupController::class, 'download'])
            ->middleware('permission:database-backup.download|manage_global_settings');
        Route::post('database/backups/{backup}/restore', [\App\Domain\System\DatabaseBackupController::class, 'restore'])
            ->middleware('permission:database-backup.restore|manage_global_settings');
        Route::delete('database/backups/{backup}', [\App\Domain\System\DatabaseBackupController::class, 'destroy'])
            ->middleware('permission:database-backup.delete|manage_global_settings');
        Route::get('database/spreadsheets/{entity}/export', [\App\Domain\System\DatabaseBackupController::class, 'exportSpreadsheet']);
        Route::post('database/spreadsheets/{entity}/preview', [\App\Domain\System\DatabaseBackupController::class, 'previewSpreadsheet']);
        Route::post('database/spreadsheets/{entity}/apply', [\App\Domain\System\DatabaseBackupController::class, 'applySpreadsheet']);
        Route::get('mentor-options', [\App\Domain\Admin\SessionMentorAssignmentController::class, 'options']);
        Route::get('booking-requests', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'adminRequests'])
            ->middleware('permission:mentor-assignment.manage');
        Route::post('booking-requests/{id}/review', [\App\Domain\Workspace\WorkspaceScheduleBookingController::class, 'adminReview'])
            ->middleware('permission:mentor-assignment.manage');
        Route::post('program-accesses/grant', [\App\Domain\Admin\ProgramAccessController::class, 'grant'])
            ->middleware('permission:program-access.grant|enrollment.manage');
        Route::post('program-accesses/{programAccess}/activate', [\App\Domain\Admin\ProgramAccessController::class, 'activate'])
            ->middleware('permission:program-access.grant|enrollment.manage');
        Route::post('program-accesses/{programAccess}/suspend', [\App\Domain\Admin\ProgramAccessController::class, 'suspend'])
            ->middleware('permission:program-access.suspend|enrollment.manage');
        Route::post('program-accesses/{programAccess}/restore', [\App\Domain\Admin\ProgramAccessController::class, 'restore'])
            ->middleware('permission:program-access.suspend|enrollment.manage');
        Route::post('program-accesses/{programAccess}/revoke', [\App\Domain\Admin\ProgramAccessController::class, 'revoke'])
            ->middleware('permission:program-access.revoke|enrollment.manage');
        Route::post('program-accesses/{programAccess}/extend', [\App\Domain\Admin\ProgramAccessController::class, 'extend'])
            ->middleware('permission:program-access.extend|enrollment.manage');

        // Installment Trackers & Drip Payment Locks
        Route::get('enrollments/installments', [\App\Domain\Admin\InstallmentController::class, 'index'])
            ->middleware('permission:enrollment.view|enrollment.manage|program-access.view|view_finance_analytics');
        Route::post('enrollments/installments/{trackerId}/bypass', [\App\Domain\Admin\InstallmentController::class, 'manualBypass'])
            ->middleware('permission:installment.bypass|installment.manage|enrollment.manage');
        Route::post('enrollments/installments/{trackerId}/mark-paid', [\App\Domain\Admin\InstallmentController::class, 'markPaid'])
            ->middleware('permission:installment.manage|enrollment.manage');
        Route::patch('enrollments/installments/{trackerId}/due-date', [\App\Domain\Admin\InstallmentController::class, 'rescheduleDueDate'])
            ->middleware('permission:installment.manage|enrollment.manage');
        Route::patch('enrollments/{programAccess}/installment-quotas', [\App\Domain\Admin\InstallmentController::class, 'updateQuotas'])
            ->middleware('permission:installment.manage|enrollment.manage');

        // Certificate Templates & Validation Queue
        Route::prefix('certificates')->group(function () {
            Route::get('templates', [\App\Domain\Certificate\AdminCertificateController::class, 'templateIndex'])
                ->middleware('permission:certificate-template.view|certificate-template.manage|component-definition.view');
            Route::post('templates', [\App\Domain\Certificate\AdminCertificateController::class, 'templateStore'])
                ->middleware('permission:certificate-template.manage');
            Route::put('templates/{id}', [\App\Domain\Certificate\AdminCertificateController::class, 'templateUpdate'])
                ->middleware('permission:certificate-template.manage');
            Route::delete('templates/{id}', [\App\Domain\Certificate\AdminCertificateController::class, 'templateDestroy'])
                ->middleware('permission:certificate-template.manage');

            Route::get('/', [\App\Domain\Certificate\AdminCertificateController::class, 'certificateIndex'])
                ->middleware('permission:certificate-validation.view|certificate-validation.approve');
            Route::post('issue-manual', [\App\Domain\Certificate\AdminCertificateController::class, 'issueManual'])
                ->middleware('permission:certificate-validation.approve');
            Route::post('{id}/approve', [\App\Domain\Certificate\AdminCertificateController::class, 'approveCertificate'])
                ->middleware('permission:certificate-validation.approve');
            Route::post('{id}/revoke', [\App\Domain\Certificate\AdminCertificateController::class, 'revokeCertificate'])
                ->middleware('permission:certificate-validation.approve');
            Route::post('{id}/restore', [\App\Domain\Certificate\AdminCertificateController::class, 'restoreCertificate'])
                ->middleware('permission:certificate-validation.approve');
        });

        // Physical Rooms (Branch Classrooms & Inventory)
        Route::get('physical-rooms', [\App\Domain\Admin\PhysicalRoomController::class, 'index'])
            ->middleware('permission:schedule-physical-room.view|schedule-physical-room.manage');
        Route::post('physical-rooms', [\App\Domain\Admin\PhysicalRoomController::class, 'store'])
            ->middleware('permission:schedule-physical-room.manage');
        Route::match(['put', 'patch'], 'physical-rooms/{id}', [\App\Domain\Admin\PhysicalRoomController::class, 'update'])
            ->middleware('permission:schedule-physical-room.manage');
        Route::delete('physical-rooms/{id}', [\App\Domain\Admin\PhysicalRoomController::class, 'destroy'])
            ->middleware('permission:schedule-physical-room.manage');

        Route::apiResource('tags', \App\Domain\Admin\TagController::class);
        Route::post('component-definitions/{componentDefinition}/restore', [\App\Domain\Admin\ComponentDefinitionController::class, 'restore'])
            ->withTrashed();
        Route::delete('component-definitions/{componentDefinition}/force', [\App\Domain\Admin\ComponentDefinitionController::class, 'forceDelete'])
            ->withTrashed();
        Route::apiResource('component-definitions', \App\Domain\Admin\ComponentDefinitionController::class)
            ->parameters(['component-definitions' => 'componentDefinition']);
        Route::get('programs/{program}/media-assets', [\App\Domain\Admin\MediaAssetController::class, 'index']);
        Route::post('programs/{program}/media-assets', [\App\Domain\Admin\MediaAssetController::class, 'store']);
        Route::scopeBindings()->delete('programs/{program}/media-assets/{mediaAsset}', [\App\Domain\Admin\MediaAssetController::class, 'destroy']);
        Route::get('media-library', [\App\Domain\Admin\MediaAssetController::class, 'library']);
        Route::post('media-library/upload', [\App\Domain\Admin\MediaAssetController::class, 'libraryUpload']);
        Route::delete('media-library/{mediaAsset}', [\App\Domain\Admin\MediaAssetController::class, 'destroyDirect']);
        Route::put('programs/{program}/tags', [\App\Domain\Admin\ProgramTagController::class, 'update']);
        Route::put('programs/{program}/components', [\App\Domain\Admin\ProgramComponentController::class, 'update']);
        Route::put('programs/{program}/installments', [\App\Domain\Admin\ProgramInstallmentController::class, 'update']);
        Route::scopeBindings()->group(function () {
            Route::post('programs/{program}/components/{programComponent}/contents/{content}/restore', [\App\Domain\Admin\ProgramComponentContentController::class, 'restore'])
                ->withTrashed();
            Route::apiResource('programs.components.contents', \App\Domain\Admin\ProgramComponentContentController::class)
                ->parameters([
                    'programs' => 'program',
                    'components' => 'programComponent',
                    'contents' => 'content',
                ]);
        });
        Route::put('programs/{program}/relations', [\App\Domain\Admin\ProgramRelationController::class, 'update']);
        Route::scopeBindings()->group(function () {
            Route::get('programs/{program}/batches/{batch}/participants', [\App\Domain\Admin\ParticipantRuleController::class, 'index'])
                ->middleware('permission:component-participant.manage|component-definition.view|manage_global_settings');
            Route::put('programs/{program}/batches/{batch}/participants/rule', [\App\Domain\Admin\ParticipantRuleController::class, 'updateRule'])
                ->middleware('permission:component-participant.manage|manage_global_settings');
            Route::post('programs/{program}/batches/{batch}/participants/groups', [\App\Domain\Admin\ParticipantRuleController::class, 'storeGroup'])
                ->middleware('permission:component-participant.manage|manage_global_settings');
            Route::put('programs/{program}/batches/{batch}/participants/groups/{groupId}', [\App\Domain\Admin\ParticipantRuleController::class, 'updateGroup'])
                ->middleware('permission:component-participant.manage|manage_global_settings');
            Route::delete('programs/{program}/batches/{batch}/participants/groups/{groupId}', [\App\Domain\Admin\ParticipantRuleController::class, 'destroyGroup'])
                ->middleware('permission:component-participant.manage|manage_global_settings');
            Route::post('programs/{program}/batches/{batch}/participants/groups/{groupId}/members', [\App\Domain\Admin\ParticipantRuleController::class, 'storeMember'])
                ->middleware('permission:component-participant.manage|manage_global_settings');
            Route::delete('programs/{program}/batches/{batch}/participants/groups/{groupId}/members/{programAccess}', [\App\Domain\Admin\ParticipantRuleController::class, 'destroyMember'])
                ->middleware('permission:component-participant.manage|manage_global_settings');
            Route::put('programs/{program}/batches/{batch}/participants/groups/{groupId}/leader', [\App\Domain\Admin\ParticipantRuleController::class, 'updateLeader'])
                ->middleware('permission:component-participant.manage|manage_global_settings');

            Route::get('programs/{program}/batches', [\App\Domain\Admin\ProgramBatchController::class, 'index']);
            Route::post('programs/{program}/batches', [\App\Domain\Admin\ProgramBatchController::class, 'store']);
            Route::get('programs/{program}/batches/{batch}', [\App\Domain\Admin\ProgramBatchController::class, 'show']);
            Route::put('programs/{program}/batches/{batch}', [\App\Domain\Admin\ProgramBatchController::class, 'update']);
            Route::delete('programs/{program}/batches/{batch}', [\App\Domain\Admin\ProgramBatchController::class, 'destroy']);
            Route::post('programs/{program}/batches/{batch}/transition', [\App\Domain\Admin\ProgramBatchController::class, 'transition']);

            Route::get('programs/{program}/batches/{batch}/sessions', [\App\Domain\Admin\ProgramSessionController::class, 'index']);
            Route::post('programs/{program}/batches/{batch}/sessions', [\App\Domain\Admin\ProgramSessionController::class, 'store']);
            Route::get('programs/{program}/batches/{batch}/sessions/{session}', [\App\Domain\Admin\ProgramSessionController::class, 'show']);
            Route::put('programs/{program}/batches/{batch}/sessions/{session}', [\App\Domain\Admin\ProgramSessionController::class, 'update']);
            Route::delete('programs/{program}/batches/{batch}/sessions/{session}', [\App\Domain\Admin\ProgramSessionController::class, 'destroy']);
            Route::post('programs/{program}/batches/{batch}/sessions/{session}/transition', [\App\Domain\Admin\ProgramSessionController::class, 'transition']);

            Route::post('programs/{program}/batches/{batch}/sessions/{session}/mentor-assignments', [\App\Domain\Admin\SessionMentorAssignmentController::class, 'store']);
            Route::delete('programs/{program}/batches/{batch}/sessions/{session}/mentor-assignments/{mentorAssignment}', [\App\Domain\Admin\SessionMentorAssignmentController::class, 'destroy']);
        });
        Route::post('programs/{program}/publish', [\App\Domain\Admin\ProgramController::class, 'publish']);
        Route::post('programs/{program}/unpublish', [\App\Domain\Admin\ProgramController::class, 'unpublish']);
        Route::post('programs/{program}/archive', [\App\Domain\Admin\ProgramController::class, 'archive']);
        Route::post('programs/{program}/restore', [\App\Domain\Admin\ProgramController::class, 'restore']);
        Route::post('programs/{program}/clone', [\App\Domain\Admin\ProgramController::class, 'clone']);
        Route::apiResource('programs', \App\Domain\Admin\ProgramController::class);

        // Users & Roles
        Route::post('branches/upload-photo', [\App\Domain\Admin\BranchController::class, 'uploadPhoto'])
            ->middleware('permission:manage_branches');
        Route::get('branches', [\App\Domain\Admin\BranchController::class, 'index'])
            ->middleware('permission:view_branches|manage_branches|manage_users_global|manage_users_branch');
        Route::post('branches', [\App\Domain\Admin\BranchController::class, 'store'])
            ->middleware('permission:manage_branches');
        Route::get('branches/{branch}', [\App\Domain\Admin\BranchController::class, 'show'])
            ->middleware('permission:view_branches|manage_branches|manage_users_global|manage_users_branch');
        Route::put('branches/{branch}', [\App\Domain\Admin\BranchController::class, 'update'])
            ->middleware('permission:manage_branches');
        Route::delete('branches/{branch}', [\App\Domain\Admin\BranchController::class, 'destroy'])
            ->middleware('permission:manage_branches');
        Route::post('branches/{branch}/staff', [\App\Domain\Admin\BranchController::class, 'assignStaff'])
            ->middleware('permission:manage_branches');
        Route::delete('branches/{branch}/staff/{user}', [\App\Domain\Admin\BranchController::class, 'removeStaff'])
            ->middleware('permission:manage_branches');
        Route::post('users/{id}/status', [\App\Domain\Admin\UserController::class, 'updateStatus'])
            ->middleware('permission:manage_users_global|manage_users_branch');
        Route::post('users/{id}/verify', [\App\Domain\Admin\UserController::class, 'updateVerification'])
            ->middleware('permission:manage_users_global|manage_users_branch');
        Route::post('users/{id}/reset-password', [\App\Domain\Admin\UserController::class, 'resetPassword'])
            ->middleware('permission:manage_users_global|manage_users_branch');
        Route::apiResource('users', \App\Domain\Admin\UserController::class)->middleware('permission:manage_users_global|manage_users_branch');
        Route::get('branch-change-requests', [\App\Domain\Admin\BranchChangeRequestController::class, 'index'])
            ->middleware('permission:manage_branches|manage_users_branch');
        Route::post('branch-change-requests/{id}/approve', [\App\Domain\Admin\BranchChangeRequestController::class, 'approve'])
            ->middleware('permission:manage_branches|manage_users_branch');
        Route::post('branch-change-requests/{id}/reject', [\App\Domain\Admin\BranchChangeRequestController::class, 'reject'])
            ->middleware('permission:manage_branches|manage_users_branch');
        Route::apiResource('roles', \App\Domain\Admin\RoleController::class)->middleware('permission:manage_roles');
        Route::get('permissions', [\App\Domain\Admin\RoleController::class, 'permissions'])->middleware('permission:view_permissions');

        // Dashboard
        Route::get('dashboard/stats', [\App\Domain\Admin\DashboardController::class, 'stats'])->middleware('permission:view_dashboard_admin|view_dashboard_finance|view_dashboard_learning');

        // Menu Management
        Route::apiResource('menus', \App\Domain\Admin\MenuController::class)->middleware('permission:manage_menus');

        // Color Palette Management
        Route::prefix('theme')->middleware('permission:manage_global_settings')->group(function () {
            Route::get('palettes', [\App\Domain\System\ColorPaletteController::class, 'index']);
            Route::post('palettes', [\App\Domain\System\ColorPaletteController::class, 'store']);
            Route::get('palettes/{id}', [\App\Domain\System\ColorPaletteController::class, 'show']);
            Route::put('palettes/{id}', [\App\Domain\System\ColorPaletteController::class, 'update']);
            Route::post('palettes/{id}/default', [\App\Domain\System\ColorPaletteController::class, 'setDefault']);
            Route::delete('palettes/{id}', [\App\Domain\System\ColorPaletteController::class, 'destroy']);
        });

        // Financial ASD Approvals & Withdrawals
        Route::get('mentors/{mentor}/withdrawal-channels', [\App\Domain\Finance\WalletController::class, 'adminMentorWithdrawalChannels'])
            ->middleware('permission:finance-withdrawal.view');
        Route::post('transactions/{id}/approve', [\App\Domain\Finance\TransactionController::class, 'approve'])
            ->middleware('permission:finance-transaction.approve');
        Route::post('transactions/{id}/reject', [\App\Domain\Finance\TransactionController::class, 'reject'])
            ->middleware('permission:finance-transaction.approve');
        Route::get('withdrawals', [\App\Domain\Finance\WalletController::class, 'adminWithdrawals'])
            ->middleware('permission:finance-withdrawal.view');
        Route::post('withdrawals/{id}/approve', [\App\Domain\Finance\WalletController::class, 'adminApproveWithdrawal'])
            ->middleware('permission:finance-withdrawal.approve');
        Route::post('withdrawals/{id}/reject', [\App\Domain\Finance\WalletController::class, 'adminRejectWithdrawal'])
            ->middleware('permission:finance-withdrawal.reject');

        // Mentor Recruitment & Attendance Management
        Route::prefix('mentor-applications')
            ->middleware('permission:manage_mentors|manage_mentor_applications')
            ->group(function () {
                Route::get('/', [\App\Domain\Learning\MentorApplicationController::class, 'index']);
                Route::get('/{id}', [\App\Domain\Learning\MentorApplicationController::class, 'show']);
                Route::patch('/{id}/status', [\App\Domain\Learning\MentorApplicationController::class, 'updateStatus']);
            });
        Route::post('sessions/{session}/attendances', [\App\Domain\Learning\SessionAttendanceController::class, 'recordAttendance'])
            ->middleware('permission:schedule-evaluation.manage|program-session.manage');

        // Store Admin (Products CRUD & Order Management)
        Route::prefix('store')->group(function () {
            Route::get('point-policy', [\App\Domain\Store\PointPolicyController::class, 'show'])
                ->middleware('permission:store-points.view|store-points.manage|manage_global_settings');
            Route::put('point-policy', [\App\Domain\Store\PointPolicyController::class, 'update'])
                ->middleware('permission:store-points.manage|manage_global_settings');
            Route::get('products', [\App\Domain\Store\StoreAdminController::class, 'productIndex'])
                ->middleware('permission:store-catalog.view|store-catalog.manage|manage_global_settings');
            Route::post('products', [\App\Domain\Store\StoreAdminController::class, 'productStore'])
                ->middleware('permission:store-catalog.manage|manage_global_settings');
            Route::put('products/{id}', [\App\Domain\Store\StoreAdminController::class, 'productUpdate'])
                ->middleware('permission:store-catalog.manage|manage_global_settings');
            Route::delete('products/{id}', [\App\Domain\Store\StoreAdminController::class, 'productDestroy'])
                ->middleware('permission:store-catalog.manage|manage_global_settings');
            Route::get('orders', [\App\Domain\Store\StoreAdminController::class, 'orderIndex'])
                ->middleware('permission:store-shipments.view|store-shipments.manage|manage_global_settings');
            Route::patch('orders/{id}/status', [\App\Domain\Store\StoreAdminController::class, 'orderUpdateStatus'])
                ->middleware('permission:store-shipments.manage|manage_global_settings');
        });
    });

    // Learning
    Route::prefix('learning')->middleware(['auth:sanctum', 'permission:view_dashboard_learning|manage_learning_content|program-content.view|program-content.manage'])->group(function () {
        // Mentors
        Route::get('mentor-candidates', [\App\Domain\Learning\MentorController::class, 'candidates'])
            ->middleware('permission:manage_learning_content');
        Route::apiResource('mentors', \App\Domain\Learning\MentorController::class)
            ->only(['index', 'show']);
        Route::apiResource('mentors', \App\Domain\Learning\MentorController::class)
            ->only(['store', 'update', 'destroy'])
            ->middleware('permission:manage_learning_content');
        Route::post('mentors/{mentor}/status', [\App\Domain\Learning\MentorController::class, 'updateStatus'])
            ->middleware('permission:manage_learning_content');

        // Schedules
        Route::get('schedules', [\App\Domain\Learning\ScheduleController::class, 'studentSchedules']);
        Route::get('mentors/{mentor}/schedules', [\App\Domain\Learning\ScheduleController::class, 'index']);
        Route::post('mentors/{mentor}/schedules', [\App\Domain\Learning\ScheduleController::class, 'store']);
        Route::put('mentors/{mentor}/schedules/{schedule}', [\App\Domain\Learning\ScheduleController::class, 'update']);
        Route::delete('mentors/{mentor}/schedules/{schedule}', [\App\Domain\Learning\ScheduleController::class, 'destroy']);

        // Curriculum
        Route::get('programs/{program}/curriculum', [\App\Domain\Learning\CurriculumController::class, 'index']);

        // Modules
        Route::post('programs/{program}/modules', [\App\Domain\Learning\CurriculumController::class, 'storeModule'])->middleware('permission:program-content.manage');
        Route::put('modules/{module}', [\App\Domain\Learning\CurriculumController::class, 'updateModule'])->middleware('permission:program-content.manage');
        Route::delete('modules/{module}', [\App\Domain\Learning\CurriculumController::class, 'destroyModule'])->middleware('permission:program-content.manage');

        // Lessons
        Route::post('modules/{module}/lessons', [\App\Domain\Learning\CurriculumController::class, 'storeLesson'])->middleware('permission:program-content.manage');
        Route::put('lessons/{lesson}', [\App\Domain\Learning\CurriculumController::class, 'updateLesson'])->middleware('permission:program-content.manage');
        Route::delete('lessons/{lesson}', [\App\Domain\Learning\CurriculumController::class, 'destroyLesson'])->middleware('permission:program-content.manage');
    });

    // Learning Extensions: Available Time, Schedule Component, Class Sessions, Evaluations & External Links
    Route::prefix('learning')->middleware('auth:sanctum')->group(function () {
        Route::get('topics', [\App\Domain\Learning\LearningTopicController::class, 'index'])
            ->middleware('permission:materials-topic.view|materials-topic.manage|manage_learning_content|manage_global_settings');
        Route::post('topics', [\App\Domain\Learning\LearningTopicController::class, 'store'])
            ->middleware('permission:materials-topic.manage|manage_learning_content|manage_global_settings');
        Route::put('topics/{id}', [\App\Domain\Learning\LearningTopicController::class, 'update'])
            ->middleware('permission:materials-topic.manage|manage_learning_content|manage_global_settings');
        Route::delete('topics/{id}', [\App\Domain\Learning\LearningTopicController::class, 'destroy'])
            ->middleware('permission:materials-topic.manage|manage_learning_content|manage_global_settings');

        // Schedule Tool > Available Time (Admin & Bulk Generator)
        Route::get('available-times', [\App\Domain\Learning\ScheduleController::class, 'adminIndex'])
            ->middleware('permission:schedule-available-time.view|schedule-available-time.manage|view_dashboard_learning');
        Route::post('available-times/bulk-generate', [\App\Domain\Learning\ScheduleController::class, 'bulkGenerate'])
            ->middleware('permission:schedule-available-time.manage');
        Route::patch('available-times/{id}', [\App\Domain\Learning\ScheduleController::class, 'updateAdmin'])
            ->middleware('permission:schedule-available-time.manage');
        Route::delete('available-times/{id}', [\App\Domain\Learning\ScheduleController::class, 'destroyAdmin'])
            ->middleware('permission:schedule-available-time.manage');

        // Component Tool > Schedule Component Definitions
        Route::get('components/schedules', [\App\Domain\Learning\ScheduleComponentController::class, 'index'])
            ->middleware('permission:component-schedule.manage|component-definition.view|program-content.view|schedule-evaluation.view|schedule-evaluation.manage');
        Route::post('components/schedules', [\App\Domain\Learning\ScheduleComponentController::class, 'store'])
            ->middleware('permission:component-schedule.manage|component-definition.create|program-content.manage');
        Route::get('components/schedules/{id}', [\App\Domain\Learning\ScheduleComponentController::class, 'show'])
            ->middleware('permission:component-schedule.manage|component-definition.view|program-content.view|schedule-evaluation.view');
        Route::put('components/schedules/{id}', [\App\Domain\Learning\ScheduleComponentController::class, 'update'])
            ->middleware('permission:component-schedule.manage|component-definition.update|program-content.manage');
        Route::delete('components/schedules/{id}', [\App\Domain\Learning\ScheduleComponentController::class, 'destroy'])
            ->middleware('permission:component-schedule.manage|component-definition.delete|program-content.manage');

        // Class Sessions: Staff management vs Student interactive check-in/reschedule/feedback
        Route::get('class-sessions', [\App\Domain\Learning\ScheduleComponentController::class, 'sessionsIndex'])
            ->middleware('permission:component-schedule.manage|schedule-evaluation.view|schedule-evaluation.manage|program-session.manage|manage_learning_content');
        Route::post('class-sessions', [\App\Domain\Learning\ScheduleComponentController::class, 'createSession'])
            ->middleware('permission:component-schedule.manage|program-session.manage|manage_learning_content');
        Route::post('sessions/{sessionId}/start', [\App\Domain\Learning\ScheduleComponentController::class, 'startSession'])
            ->middleware('permission:component-schedule.manage|schedule-evaluation.manage|program-session.manage|manage_learning_content');
        Route::post('sessions/{sessionId}/override-attendance', [\App\Domain\Learning\ScheduleComponentController::class, 'overrideAttendance'])
            ->middleware('permission:component-schedule.manage|schedule-evaluation.manage|manage_learning_content');
        Route::post('sessions/{sessionId}/documentation', [\App\Domain\Learning\ScheduleComponentController::class, 'uploadDocumentation'])
            ->middleware('permission:component-schedule.manage|schedule-evaluation.manage|manage_learning_content');

        // Student self-service endpoints (ownership & override guards enforced in controller)
        Route::post('sessions/{sessionId}/check-in', [\App\Domain\Learning\ScheduleComponentController::class, 'checkIn']);
        Route::post('sessions/{sessionId}/reschedule', [\App\Domain\Learning\ScheduleComponentController::class, 'reschedule']);
        Route::post('sessions/{sessionId}/feedback', [\App\Domain\Learning\ScheduleComponentController::class, 'submitFeedback']);

        // Monitor > Schedule Evaluation Recap
        Route::get('schedule-evaluations', [\App\Domain\Learning\ScheduleComponentController::class, 'evaluationsIndex'])
            ->middleware('permission:schedule-evaluation.view|schedule-evaluation.manage|component-schedule.manage|manage_learning_content');

        // Component Tool > External Links
        Route::get('components/links', [\App\Domain\Learning\ExternalLinkController::class, 'index'])
            ->middleware('permission:component-link.manage|component-definition.view|program-content.view|view_dashboard_learning');
        Route::post('components/links', [\App\Domain\Learning\ExternalLinkController::class, 'store'])
            ->middleware('permission:component-link.manage|component-definition.create|program-content.manage');
        Route::put('components/links/{id}', [\App\Domain\Learning\ExternalLinkController::class, 'update'])
            ->middleware('permission:component-link.manage|component-definition.update|program-content.manage');
        Route::delete('components/links/{id}', [\App\Domain\Learning\ExternalLinkController::class, 'destroy'])
            ->middleware('permission:component-link.manage|component-definition.delete|program-content.manage');
    });

    // Finance
    Route::prefix('finance')->middleware(['auth:sanctum', 'permission:view_dashboard_finance|view_finance_reports|view_finance_analytics'])->group(function () {
        Route::apiResource('transactions', \App\Domain\Finance\TransactionController::class)
            ->only(['index', 'show'])
            ->middleware('permission:finance-transaction.view|finance-transaction.manage');
        Route::apiResource('transactions', \App\Domain\Finance\TransactionController::class)
            ->only(['store', 'update', 'destroy'])
            ->middleware('permission:finance-transaction.manage');
        Route::get('transactions/stats/summary', [\App\Domain\Finance\TransactionController::class, 'stats'])
            ->middleware('permission:finance-transaction.view|finance-transaction.manage');
        Route::post('transactions/{id}/approve', [\App\Domain\Finance\TransactionController::class, 'approve'])
            ->middleware('permission:finance-transaction.approve');
        Route::post('transactions/{id}/reject', [\App\Domain\Finance\TransactionController::class, 'reject'])
            ->middleware('permission:finance-transaction.approve');
        Route::get('withdrawals', [\App\Domain\Finance\WalletController::class, 'adminWithdrawals'])
            ->middleware('permission:finance-withdrawal.view');
        Route::post('withdrawals/{id}/approve', [\App\Domain\Finance\WalletController::class, 'adminApproveWithdrawal'])
            ->middleware('permission:finance-withdrawal.approve');
        Route::post('withdrawals/{id}/reject', [\App\Domain\Finance\WalletController::class, 'adminRejectWithdrawal'])
            ->middleware('permission:finance-withdrawal.reject');

        Route::apiResource('invoices', \App\Domain\Finance\InvoiceController::class)
            ->only(['index', 'show'])
            ->middleware('permission:finance-invoice.view|finance-invoice.manage');
        Route::apiResource('invoices', \App\Domain\Finance\InvoiceController::class)
            ->only(['store', 'update', 'destroy'])
            ->middleware('permission:finance-invoice.manage');

        // Wallet Holds & Dispute Escrow
        Route::get('holds', [\App\Domain\Finance\WalletHoldController::class, 'index'])
            ->middleware('permission:finance-transaction.view|finance-transaction.manage');
        Route::post('holds', [\App\Domain\Finance\WalletHoldController::class, 'store'])
            ->middleware('permission:finance-transaction.manage');
        Route::post('holds/{id}/release', [\App\Domain\Finance\WalletHoldController::class, 'release'])
            ->middleware('permission:finance-transaction.manage');
        Route::post('holds/{id}/forfeit', [\App\Domain\Finance\WalletHoldController::class, 'forfeit'])
            ->middleware('permission:finance-transaction.manage');

        // Reports
        Route::get('reports/custom', [\App\Domain\Finance\ReportController::class, 'custom'])->middleware('permission:view_finance_reports|finance-report.view');
        Route::get('revenue/daily', [\App\Domain\Finance\ReportController::class, 'dailyRevenue'])->middleware('permission:view_finance_reports|finance-report.view');
        Route::get('revenue/summary', [\App\Domain\Finance\ReportController::class, 'summary'])->middleware('permission:view_finance_reports|finance-report.view');
    });

    // Admin Finance Orders Monitoring & Manual Settlement
    Route::prefix('finance/orders')->middleware('auth:sanctum')->group(function () {
        Route::get('/', [\App\Domain\Sales\OrderController::class, 'adminIndex'])
            ->middleware('permission:finance-order.view|finance-order.manage|view_finance_analytics');
        Route::post('{id}/confirm', [\App\Domain\Sales\OrderController::class, 'adminConfirmPaid'])
            ->middleware('permission:finance-order.manage|finance-transaction.approve');
        Route::patch('{id}/status', [\App\Domain\Sales\OrderController::class, 'adminUpdateStatus'])
            ->middleware('permission:finance-order.manage');
    });

    // Analytics
    Route::prefix('analytics')->middleware(['auth:sanctum', 'permission:view_student_progress|view_finance_analytics|view_dashboard_learning'])->group(function () {
        Route::get('exams/{id}', [\App\Domain\Analytics\AnalyticsController::class, 'examAnalytics']);
        Route::get('user/progress', [\App\Domain\Analytics\AnalyticsController::class, 'userProgress']);
        Route::get('user/performance', [\App\Domain\Analytics\AnalyticsController::class, 'performanceMetrics']);
        Route::get('recommendations', [\App\Domain\Analytics\AnalyticsController::class, 'recommendations']);
    });

    // Store (Public catalog)
    Route::prefix('store')->group(function () {
        Route::get('products', [\App\Domain\Store\StoreController::class, 'products']);
        Route::get('products/{slug}', [\App\Domain\Store\StoreController::class, 'showProduct']);
    });

    // Store (Authenticated orders) & Points
    Route::prefix('store')->middleware('auth:sanctum')->group(function () {
        Route::post('orders', [\App\Domain\Store\StoreController::class, 'createOrder']);
        Route::get('orders', [\App\Domain\Store\StoreController::class, 'orders']);
        Route::get('orders/{id}', [\App\Domain\Store\StoreController::class, 'showOrder']);
        Route::post('orders/{id}/cancel', [\App\Domain\Store\StoreController::class, 'cancelOrder']);
        Route::post('orders/{id}/confirm-received', [\App\Domain\Store\StoreController::class, 'confirmReceived']);
        Route::post('orders/{id}/refund', [\App\Domain\Store\StoreController::class, 'refundOrder']);
    });

    Route::prefix('missions')->middleware('auth:sanctum')->group(function () {
        Route::get('me', [\App\Domain\Gamification\MissionController::class, 'me']);
        Route::post('streak/check-in', [\App\Domain\Gamification\MissionController::class, 'checkIn']);
        Route::post('{missionId}/claim', [\App\Domain\Gamification\MissionController::class, 'claim']);
    });

    Route::prefix('points')->middleware('auth:sanctum')->group(function () {
        Route::get('me', [\App\Domain\Gamification\PointController::class, 'me']);
        Route::get('leaderboard', [\App\Domain\Gamification\PointController::class, 'leaderboard']);
        Route::post('pin', [\App\Domain\Gamification\PointController::class, 'setPin']);
    });

    // Certificates (Public Verification & Workspace Access)
    Route::get('certificates/verify/{certificateNumber}', [\App\Domain\Certificate\CertificateController::class, 'verify']);
    Route::prefix('workspace')->middleware('auth:sanctum')->group(function () {
        Route::get('certificates/{accessId}', [\App\Domain\Certificate\CertificateController::class, 'showOrClaim']);
        Route::get('my-certificates', [\App\Domain\Certificate\CertificateController::class, 'myCertificates']);
    });

    // Super Admin AMS Consolidation
    Route::prefix('admin/ams')->middleware('auth:sanctum')->group(function () {
        Route::get('consolidation', [\App\Domain\Admin\AmsConsolidationController::class, 'index']);
    });
});
