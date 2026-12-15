<?php

use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\BackupController;
use App\Http\Controllers\API\GoogleOAuthController;
use App\Http\Controllers\API\UserController;
use App\Http\Controllers\API\GeoController;
use App\Http\Controllers\API\DepartmentController;
use App\Http\Controllers\API\OfficeController;
use App\Http\Controllers\API\PositionController;
use App\Http\Controllers\API\DashboardController;
use App\Http\Controllers\API\AttendanceController;
use App\Http\Controllers\API\DocumentTemplateController;
use App\Http\Controllers\API\WorkScheduleController;
use App\Http\Controllers\API\MeetingRoomController;
use App\Http\Controllers\API\RoomBookingController;
use App\Http\Controllers\API\WeeklyReportController;
use App\Http\Controllers\API\LeaveRequestController;
use App\Http\Controllers\API\InboundDocumentController;
use App\Http\Controllers\API\WorkingGroupController;
use App\Http\Controllers\API\HikvisionAttendanceController;
use App\Http\Controllers\API\ActingAssignmentController;
use App\Http\Controllers\API\WorkflowConfigController;
use App\Http\Controllers\API\FileAccessController;
use App\Http\Controllers\API\OutboundDocumentController;
use App\Http\Controllers\API\TelegramController;

use Illuminate\Support\Facades\Route;


Route::post('/signin', [AuthController::class, 'signin'])->name('login');
Route::post('/send/reset-password-email', [AuthController::class, 'sendResetPasswordEmail']);
Route::post('/set/new-password', [AuthController::class, 'setNewPassword'])->name('set.new-password');

Route::prefix('google')->group(function () {
    Route::get('/oauth/redirect', [GoogleOAuthController::class, 'googleOAuthRedirect']);
    Route::get('/oauth/callback', [GoogleOAuthController::class, 'googleOAuthCallback']);
    Route::post('/oauth/exchange/token', [GoogleOAuthController::class, 'googleOAuthExchangeToken'])->middleware('auth:sanctum');
});

Route::get('/provinces', [GeoController::class, 'getProvinces']);
Route::get('/districts/by/province/{id}', [GeoController::class, 'getDistrictsByProvince']);
Route::get('/communes/by/district/{id}', [GeoController::class, 'getCommunesByDistrict']);
Route::get('/villages/by/commune/{id}', [GeoController::class, 'getVillagesByCommune']);
Route::get('/manage/get-dashboard-summary', [AttendanceController::class, 'getDashboardSummary']);

// HIKVISION Biometric Event Push (Webhook for Terminals)
Route::post('/attendance/hikvision/event', [HikvisionAttendanceController::class, 'handleWebhook']);
Route::post('/attendance/hikvision/webhook', [HikvisionAttendanceController::class, 'handleWebhook']);

// Private File Access via Temporary Signed Route (middleware: signed only)
Route::get('/files', [FileAccessController::class, 'show'])->middleware('signed')->name('files.show');

Route::middleware(['auth:sanctum', 'enabled'])->group(function () {
    Route::post('/signout', [AuthController::class, 'signout']);
    Route::put('/create/password', [AuthController::class, 'createPassword']);
    Route::put('/change/password', [AuthController::class, 'changePassword']);
    Route::put('/update/profile-image', [AuthController::class, 'updateProfileImage']);
    Route::delete('/delete/profile-image', [AuthController::class, 'deleteProfileImage']);
    Route::post('/update/signature-image', [AuthController::class, 'updateSignatureImage']);
    Route::put('/update/signature-image', [AuthController::class, 'updateSignatureImage']);
    Route::delete('/delete/signature-image', [AuthController::class, 'deleteSignatureImage']);
    Route::get('/users/{id}/signature-image', [AuthController::class, 'getSignatureImage']);
    Route::get('/my-signature', [AuthController::class, 'getSignatureImage']);
    Route::get('/manage/dashboard/stats', [DashboardController::class, 'getStats']);
    Route::get('/manage/profile', [AuthController::class, 'getProfile']);
    Route::get('/document-templates', [DocumentTemplateController::class, 'index']);

    // ការកំណត់ Telegram ផ្ទាល់ខ្លួន (អនុញ្ញាតគ្រប់ User ទាំងអស់)
    Route::prefix('telegram')->group(function () {
        Route::get('/status', [TelegramController::class, 'status']);
        Route::post('/link-token', [TelegramController::class, 'createLinkToken']);
        Route::post('/verify-link', [TelegramController::class, 'verifyLink']);
        Route::post('/settings', [TelegramController::class, 'updateSettings']);
        Route::post('/test', [TelegramController::class, 'test']);
    });

    // បន្ទប់ប្រជុំ (Meeting Rooms - គ្រប់គ្រងដោយ Admin/Manager ឬមើលដោយមន្ត្រី)
    Route::prefix('meeting-rooms')->group(function () {
        Route::get('/', [MeetingRoomController::class, 'index']);
        Route::get('/availability', [MeetingRoomController::class, 'checkAvailability']);
        Route::get('/{id}', [MeetingRoomController::class, 'show']);
        Route::post('/', [MeetingRoomController::class, 'store']);
        Route::match(['PUT', 'POST'], '/{id}', [MeetingRoomController::class, 'update']);
        Route::delete('/{id}', [MeetingRoomController::class, 'destroy']);
    });

    // ការកក់បន្ទប់ប្រជុំ (Room Bookings - Admin អាចគ្រប់គ្រង/អនុម័តតាម manage-meeting-rooms)
    Route::prefix('room-bookings')->group(function () {
        Route::get('/', [RoomBookingController::class, 'index']);
        Route::get('/timetable', [RoomBookingController::class, 'timetable']);
        Route::get('/my-bookings', [RoomBookingController::class, 'myBookings'])->middleware('officer.only');
        Route::get('/{id}', [RoomBookingController::class, 'show']);
        Route::post('/', [RoomBookingController::class, 'store'])->middleware('officer.only');
        Route::match(['PUT', 'POST'], '/{id}', [RoomBookingController::class, 'update']);
        Route::match(['POST', 'PATCH'], '/{id}/cancel', [RoomBookingController::class, 'cancel']);
        Route::match(['POST', 'PATCH'], '/{id}/approve', [RoomBookingController::class, 'approve']);
        Route::match(['POST', 'PATCH'], '/{id}/reject', [RoomBookingController::class, 'reject']);
        Route::delete('/{id}', [RoomBookingController::class, 'destroy']);
    });

    // ==================== មុខងារប្រតិបត្តិការរបស់មន្ត្រី (ហាមឃាត់គណនី ADMIN) ====================
    Route::middleware('officer.only')->group(function () {
        Route::get('/my-attendances', [AttendanceController::class, 'myAttendances']);
        Route::get('/my-profile', [AuthController::class, 'getProfile']);
        Route::get('/workflow-configs/my-config', [WorkflowConfigController::class, 'myConfig'])->middleware('acting');
        Route::get('/acting/mine', [ActingAssignmentController::class, 'mine']);

        // កាលវិភាគការងារ និងកិច្ចប្រជុំ (Work Schedules & Meetings)
        Route::prefix('work-schedules')->group(function () {
            Route::get('/', [WorkScheduleController::class, 'index']);
            Route::get('/summary', [WorkScheduleController::class, 'summary']);
            Route::get('/{id}', [WorkScheduleController::class, 'show']);
            Route::post('/', [WorkScheduleController::class, 'store']);
            Route::put('/{id}', [WorkScheduleController::class, 'update']);
            Route::patch('/{id}/status', [WorkScheduleController::class, 'updateStatus']);
            Route::delete('/{id}', [WorkScheduleController::class, 'destroy']);
        });

        // របាយការណ៍ការងារប្រចាំសប្តាហ៍ (Weekly Reports)
        Route::prefix('weekly-reports')->group(function () {
            Route::get('/', [WeeklyReportController::class, 'index']);
            Route::get('/stats', [WeeklyReportController::class, 'stats']);
            Route::get('/filter-options', [WeeklyReportController::class, 'filterOptions']);
            Route::get('/{id}', [WeeklyReportController::class, 'show']);
            Route::post('/', [WeeklyReportController::class, 'store']);
            Route::match(['PUT', 'POST'], '/{id}', [WeeklyReportController::class, 'update']);
            Route::patch('/{id}/submit', [WeeklyReportController::class, 'submit']);
            Route::patch('/{id}/review', [WeeklyReportController::class, 'review']);
            Route::delete('/{id}', [WeeklyReportController::class, 'destroy']);
            Route::get('/{id}/download-attachment', [WeeklyReportController::class, 'downloadAttachment']);
            Route::patch('/tasks/{taskId}/status', [WeeklyReportController::class, 'updateTaskStatus']);
        });

        // ច្បាប់ឈប់សម្រាក (Leave Requests)
        Route::prefix('leave-requests')->group(function () {
            Route::get('/', [LeaveRequestController::class, 'index']);
            Route::get('/stats', [LeaveRequestController::class, 'stats']);
            Route::get('/next-approvers', [LeaveRequestController::class, 'getNextApproverCandidates']);
            Route::get('/{id}', [LeaveRequestController::class, 'show']);
            Route::post('/', [LeaveRequestController::class, 'store']);
            Route::match(['PUT', 'POST'], '/{id}', [LeaveRequestController::class, 'update']);
            Route::patch('/{id}/submit', [LeaveRequestController::class, 'submit']);
            Route::post('/{id}/action', [LeaveRequestController::class, 'processAction']);
            Route::post('/{id}/cancel', [LeaveRequestController::class, 'cancel']);
            Route::delete('/{id}', [LeaveRequestController::class, 'destroy']);
            Route::get('/{id}/download-attachment', [LeaveRequestController::class, 'downloadAttachment']);
        });

        // គ្រប់គ្រងលំហូរឯកសារចូលមក ន.ប.ធ. (Inbound Documents)
        Route::prefix('inbound-documents')->middleware('acting')->group(function () {
            Route::get('/generate-number', [InboundDocumentController::class, 'generateNextNumber']);
            Route::get('/recipients-options', [InboundDocumentController::class, 'recipientsOptions']);
            Route::get('/stats', [InboundDocumentController::class, 'stats']);
            Route::get('/deleted-history', [InboundDocumentController::class, 'deletedHistory']);
            Route::get('/my-signature', [InboundDocumentController::class, 'mySignatureImage']);
            Route::post('/telegram-settings', [InboundDocumentController::class, 'updateTelegramSettings']);
            Route::post('/test-telegram', [InboundDocumentController::class, 'testTelegram']);
            Route::get('/sender-organizations', [InboundDocumentController::class, 'getSenderOrganizations']);
            Route::post('/sender-organizations', [InboundDocumentController::class, 'storeSenderOrganization']);
            Route::delete('/sender-organizations/{id}', [InboundDocumentController::class, 'deleteSenderOrganization']);
            Route::get('/responses/{responseId}/download', [InboundDocumentController::class, 'downloadResponseFile']);
            Route::get('/responses/{responseId}/view', [InboundDocumentController::class, 'viewResponseFile']);
            Route::get('/responses/{responseId}', [InboundDocumentController::class, 'getResponseDetail']);
            Route::match(['PUT', 'POST'], '/responses/{responseId}', [InboundDocumentController::class, 'updateResponseDraft']);
            Route::get('/assignments/{assignmentId}/view-annotated', [InboundDocumentController::class, 'viewAssignmentAnnotatedFile']);
            Route::get('/assignments/{assignmentId}/download-annotated', [InboundDocumentController::class, 'downloadAssignmentAnnotatedFile']);
            Route::get('/{id}/tracking-flow', [InboundDocumentController::class, 'getTrackingFlow']);
            Route::get('/', [InboundDocumentController::class, 'index']);
            Route::post('/', [InboundDocumentController::class, 'store']);
            Route::get('/{id}', [InboundDocumentController::class, 'show']);
            Route::match(['PUT', 'POST'], '/{id}', [InboundDocumentController::class, 'update']);
            Route::get('/{id}/routing-slip-data', [InboundDocumentController::class, 'routingSlipData']);
            Route::patch('/{id}/send-to-assistant', [InboundDocumentController::class, 'sendToAssistant']);
            Route::post('/{id}/assistant-receive', [InboundDocumentController::class, 'assistantReceiveAndSubmitToDg']);
            Route::post('/{id}/assistant-review', [InboundDocumentController::class, 'markAssistantReviewed']);
            Route::post('/{id}/recall', [InboundDocumentController::class, 'recall']);
            Route::post('/{id}/dg-annotate', [InboundDocumentController::class, 'dgAnnotate']);
            Route::post('/{id}/assistant-dispatch', [InboundDocumentController::class, 'assistantDispatch']);
            Route::post('/{id}/forward', [InboundDocumentController::class, 'forward']);
            Route::post('/{id}/acknowledge', [InboundDocumentController::class, 'acknowledge']);
            Route::get('/{id}/next-response-approvers', [InboundDocumentController::class, 'getNextResponseApprovers']);
            Route::post('/{id}/submit-response', [InboundDocumentController::class, 'submitResponseDraft']);
            Route::post('/{id}/response-action', [InboundDocumentController::class, 'processResponseAction']);
            Route::get('/{id}/download-original', [InboundDocumentController::class, 'downloadOriginalFile']);
            Route::get('/{id}/download-annotated', [InboundDocumentController::class, 'downloadAnnotatedFile']);
            Route::get('/{id}/view-original', [InboundDocumentController::class, 'viewOriginalFile']);
            Route::get('/{id}/view-annotated', [InboundDocumentController::class, 'viewAnnotatedFile']);
            Route::delete('/{id}', [InboundDocumentController::class, 'destroy']);
        });

        // គ្រប់គ្រងឯកសារចេញ / របាយការណ៍ / កំណត់បង្ហាញ (Outbound Documents / Response Letters / Reports)
        Route::prefix('outbound-documents')->group(function () {
            Route::get('/options', [OutboundDocumentController::class, 'options']);
            Route::get('/inbound-options', [OutboundDocumentController::class, 'inboundOptions']);
            Route::get('/quick-phrases', [OutboundDocumentController::class, 'getQuickPhrases']);
            Route::post('/quick-phrases', [OutboundDocumentController::class, 'saveQuickPhrase']);
            Route::delete('/quick-phrases/{index}', [OutboundDocumentController::class, 'deleteQuickPhrase']);
            Route::get('/', [OutboundDocumentController::class, 'index']);
            Route::post('/', [OutboundDocumentController::class, 'store']);
            Route::get('/{id}', [OutboundDocumentController::class, 'show']);
            Route::match(['PUT', 'POST'], '/{id}', [OutboundDocumentController::class, 'update']);
            Route::patch('/{id}/content', [OutboundDocumentController::class, 'updateContent']);
            Route::get('/{id}/opinion-slots', [OutboundDocumentController::class, 'getOpinionSlots']);
            Route::patch('/{id}/opinion-placement', [OutboundDocumentController::class, 'updateOpinionPlacement']);
            Route::get('/{id}/rendered-html', [OutboundDocumentController::class, 'getRenderedHtml']);
            Route::post('/{id}/review-action', [OutboundDocumentController::class, 'reviewAction']);
            Route::post('/{id}/recall', [OutboundDocumentController::class, 'recall']);
            Route::post('/{id}/reassign', [OutboundDocumentController::class, 'reassign']);
            Route::post('/{id}/cancel', [OutboundDocumentController::class, 'cancel']);
            Route::get('/{id}/download-file', [OutboundDocumentController::class, 'downloadFile']);
            Route::get('/{id}/view-file', [OutboundDocumentController::class, 'viewFile']);
            Route::get('/{id}/revisions/{revisionId}/view-file', [OutboundDocumentController::class, 'viewRevisionFile']);
            Route::get('/{id}/revisions/{revisionId}/download-file', [OutboundDocumentController::class, 'downloadRevisionFile']);
            Route::delete('/{id}', [OutboundDocumentController::class, 'destroy']);
        });
    });

    // គ្រប់គ្រងក្រុមការងារ (Working Groups)
    Route::prefix('working-groups')->group(function () {
        Route::get('/all', [WorkingGroupController::class, 'all']);
        Route::get('/member-options', [WorkingGroupController::class, 'memberOptions']);
        Route::get('/', [WorkingGroupController::class, 'index']);
        Route::get('/{id}', [WorkingGroupController::class, 'show']);

        // Write actions restricted to Admin / users with working-groups permission
        Route::middleware('admin')->group(function () {
            Route::post('/', [WorkingGroupController::class, 'store']);
            Route::match(['PUT', 'POST'], '/{id}', [WorkingGroupController::class, 'update']);
            Route::delete('/{id}', [WorkingGroupController::class, 'destroy']);
            Route::post('/{id}/members', [WorkingGroupController::class, 'addMember']);
            Route::delete('/{id}/members/{memberId}', [WorkingGroupController::class, 'removeMember']);
        });
    });
    
    Route::middleware('admin')->prefix('manage')->group(function () {
        
        // 1. Users & Employees Routes (Unified under UserController)
        Route::prefix('users')->group(function () {
            Route::get('/', [UserController::class, 'getUsers']);
            Route::get('/read/{id}', [UserController::class, 'readUser']);
            Route::post('/create', [UserController::class, 'createUser']);
            Route::match(['PUT', 'POST'], '/update/{id}', [UserController::class, 'updateUser']);
            Route::put('/permissions/{id}', [UserController::class, 'updateUserPermissions']);
            Route::patch('/toggle-status/{id}', [UserController::class, 'toggleUserStatus']);
            Route::delete('/delete/{id}', [UserController::class, 'deleteUser']);
            Route::post('/import', [UserController::class, 'importUsers']);
        });
       
        // Backups Routes
        Route::prefix('backups')->group(function () {
            Route::get('/', [BackupController::class, 'getBackups']);
            Route::post('/create', [BackupController::class, 'createBackup']);
            Route::get('/download/{filename}', [BackupController::class, 'downloadBackup']);
            Route::delete('/delete/{filename}', [BackupController::class, 'deleteBackup']);
        });

        // 2. Departments (គ្រប់គ្រងនាយកដ្ឋាន)
        Route::prefix('departments')->group(function () {
            Route::get('/', [DepartmentController::class, 'getDepartments']);
            Route::get('/read/{id}', [DepartmentController::class, 'readDepartment']);
            Route::post('/create', [DepartmentController::class, 'createDepartment']);
            Route::put('/update/{id}', [DepartmentController::class, 'updateDepartment']);
            Route::delete('/delete/{id}', [DepartmentController::class, 'deleteDepartment']);
        });

        // 3. Offices (គ្រប់គ្រងការិយាល័យ)
        Route::prefix('offices')->group(function () {
            Route::get('/', [OfficeController::class, 'getOffices']);
            Route::get('/by-department/{department_id}', [OfficeController::class, 'getOfficesByDepartment']);
            Route::post('/create', [OfficeController::class, 'createOffice']);
            Route::put('/update/{id}', [OfficeController::class, 'updateOffice']);
            Route::delete('/delete/{id}', [OfficeController::class, 'deleteOffice']);
        });

        // 4. Positions (គ្រប់គ្រងតួនាទី)
        Route::prefix('positions')->group(function () {
            Route::get('/', [PositionController::class, 'getPositions']);
            Route::post('/create', [PositionController::class, 'createPosition']);
            Route::get('/read/{id}', [PositionController::class, 'readPosition']);
            Route::put('/update/{id}', [PositionController::class, 'updatePosition']);
            Route::delete('/delete/{id}', [PositionController::class, 'deletePosition']);
        });


        // 5. Attendances (គ្រប់គ្រងវត្តមាន)
        // routeName សម្រាប់ទាញយកបញ្ជីវត្តមានប្រចាំថ្ងៃ (អាចផ្ញើ query date មកជាមួយបាន)
        Route::get('/attendances', [AttendanceController::class, 'index']);
        
        // routeName សម្រាប់រក្សាទុក ឬកែប្រែវត្តមានមន្ត្រី
        Route::post('/attendances/save', [AttendanceController::class, 'store']);
        Route::post('/attendances/import', [AttendanceController::class, 'import']);

        // 5b. HIKVISION Biometric Devices & Logs Management
        Route::prefix('manage/biometric-devices')->group(function () {
            Route::get('/', [HikvisionAttendanceController::class, 'getDevices']);
            Route::post('/', [HikvisionAttendanceController::class, 'storeDevice']);
            Route::put('/{id}', [HikvisionAttendanceController::class, 'updateDevice']);
            Route::delete('/{id}', [HikvisionAttendanceController::class, 'deleteDevice']);
            Route::post('/{id}/test', [HikvisionAttendanceController::class, 'testConnection']);
            Route::post('/{id}/sync', [HikvisionAttendanceController::class, 'syncDevice']);
            Route::get('/logs/list', [HikvisionAttendanceController::class, 'getDeviceLogs']);
            Route::get('/setup-info', [HikvisionAttendanceController::class, 'getSetupInfo']);
        });

        // 6. Document Templates (គ្រប់គ្រងគំរូឯកសារ)
        Route::prefix('document-templates')->group(function () {
            Route::get('/', [DocumentTemplateController::class, 'index']);
            Route::post('/create', [DocumentTemplateController::class, 'store']);
            Route::post('/update/{id}', [DocumentTemplateController::class, 'update']);
            Route::delete('/delete/{id}', [DocumentTemplateController::class, 'destroy']);
        });

        // 7. Workflow Setup (View Type Group & Sending Type Group)
        Route::prefix('workflow-configs')->group(function () {
            // ការធ្វើការជំនួស (Acting / Handover)
            Route::get('/acting', [ActingAssignmentController::class, 'index']);
            Route::post('/acting', [ActingAssignmentController::class, 'store']);
            Route::post('/acting/{id}/revoke', [ActingAssignmentController::class, 'revoke']);
            Route::get('/', [WorkflowConfigController::class, 'index']);
            Route::get('/options', [WorkflowConfigController::class, 'options']);
            Route::get('/{userId}', [WorkflowConfigController::class, 'show']);
            Route::post('/save', [WorkflowConfigController::class, 'storeOrUpdate']);
            Route::post('/batch-save', [WorkflowConfigController::class, 'batchUpdate']);
            Route::delete('/{userId}', [WorkflowConfigController::class, 'destroy']);
        });
    });
});