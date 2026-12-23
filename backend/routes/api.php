<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AdminLogFixController;
use App\Http\Controllers\Api\AdminSystemHealthController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanyBufferController;
use App\Http\Controllers\Api\CompanyChannelsController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CompanyDentalController;
use App\Http\Controllers\Api\CompanyModulesController;
use App\Http\Controllers\Api\CompanyStadiumController;
use App\Http\Controllers\Api\ClinicPortalController;
use App\Http\Controllers\Api\DoctorPortalController;
use App\Http\Controllers\Api\StadiumPortalController;
use App\Http\Controllers\Api\StorefrontController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

// Public Authentication
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
});

// Inbound WhatsApp Webhooks (n8n / API & Direct WAHA Auto-Reply)
Route::post('/webhook/whatsapp', [WebhookController::class, 'whatsapp']);
Route::post('/webhook/waha', [WebhookController::class, 'waha']);

// Signed internal callback from Host AI Fixer Bridge (HMAC-SHA256 verified)
Route::post('/webhook/fixer/tickets/{id}/callback', [AdminLogFixController::class, 'callback']);

// Official Meta WhatsApp Cloud API Webhooks
Route::get('/webhook/meta', [WebhookController::class, 'verifyMetaWebhook']);
Route::post('/webhook/meta', [WebhookController::class, 'handleMetaWebhook']);
Route::get('/webhook/meta/{company}', [WebhookController::class, 'verifyMetaWebhook']);
Route::post('/webhook/meta/{company}', [WebhookController::class, 'handleMetaWebhook']);

// Official Meta Instagram Messaging & Comments Webhooks
Route::get('/webhook/instagram', [WebhookController::class, 'verifyInstagramWebhook']);
Route::post('/webhook/instagram', [WebhookController::class, 'handleInstagramWebhook']);
Route::get('/webhook/instagram/{company}', [WebhookController::class, 'verifyInstagramWebhook']);
Route::post('/webhook/instagram/{company}', [WebhookController::class, 'handleInstagramWebhook']);

// Official Meta Facebook Messenger & Page Comments Webhooks
Route::get('/webhook/messenger', [WebhookController::class, 'verifyMessengerWebhook']);
Route::post('/webhook/messenger', [WebhookController::class, 'handleMessengerWebhook']);
Route::get('/webhook/messenger/{company}', [WebhookController::class, 'verifyMessengerWebhook']);
Route::post('/webhook/messenger/{company}', [WebhookController::class, 'handleMessengerWebhook']);

// SendPulse Instagram DM & Comment-to-DM Webhooks (Global multi-tenant by bot_id & per-company)
Route::post('/webhook/sendpulse', [WebhookController::class, 'handleSendPulseWebhook']);
Route::post('/webhook/sendpulse/{companyId}', [WebhookController::class, 'handleSendPulseWebhook'])->whereNumber('companyId');

// Public signed booking deposit receipt image viewer
Route::get('/booking-receipts/{appointment}/{hash}', [CompanyController::class, 'serveBookingReceipt']);

// Public media streamer (used for Instagram publishing & catalog images via /api/* proxy)
Route::get('/public-media/{path}', [CompanyChannelsController::class, 'servePublicMedia'])->where('path', '.*');

// Public Mini Storefront & Multi-Item Cart Checkout
Route::get('/store/{slug}', [StorefrontController::class, 'show']);
Route::post('/store/{slug}/checkout', [StorefrontController::class, 'checkout']);

// Public Clinic Portal (Appointments, Complaints, Inquiries)
Route::get('/clinic/{slug}', [ClinicPortalController::class, 'show']);
Route::post('/clinic/{slug}/appointments', [ClinicPortalController::class, 'bookAppointment']);
Route::post('/clinic/{slug}/complaints', [ClinicPortalController::class, 'submitComplaint']);
Route::post('/clinic/{slug}/inquiries', [ClinicPortalController::class, 'submitInquiry']);

// Public Stadium Portal (Hourly & Consecutive 2h Slots + Recurring Weekly Bookings)
Route::get('/stadium/{slug}/slots', [StadiumPortalController::class, 'slots']);
Route::post('/stadium/{slug}/book', [StadiumPortalController::class, 'book']);

// Public read of active companies list for simulator / dropdown
Route::get('/companies/public', function () {
    return response()->json([
        'companies' => \App\Models\Company::select('id', 'name', 'status', 'whatsapp_number', 'subscription_expires_at')
            ->get()
            ->map(function ($c) {
                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'is_active' => $c->isSubscriptionActive(),
                    'whatsapp_number' => $c->whatsapp_number,
                ];
            })
    ]);
});

// Protected Routes
Route::middleware('auth:sanctum')->group(function () {
    // Current User
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Live AI Test Chat from Dashboard
    Route::post('/ai/test-chat', [WebhookController::class, 'testChat']);

    // Direct alias for companies list
    Route::get('/companies', [AdminController::class, 'companies']);

    // Super Admin Routes
    Route::prefix('admin')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard']);
        Route::get('/feature-catalog', [AdminController::class, 'featureCatalog']);

        Route::get('/companies', [AdminController::class, 'companies']);
        Route::post('/companies', [AdminController::class, 'createCompany']);
        Route::get('/companies/{id}', [AdminController::class, 'showCompany']);
        Route::put('/companies/{id}', [AdminController::class, 'updateCompany']);
        Route::put('/companies/{id}/features', [AdminController::class, 'updateCompanyFeatures']);
        Route::post('/companies/{id}/approve', [AdminController::class, 'approveCompany']);
        Route::post('/companies/{id}/send-email', [AdminController::class, 'sendCompanyEmail']);
        Route::post('/companies/{id}/credentials', [AdminController::class, 'updateCompanyCredentials']);
        Route::post('/companies/{id}/toggle-status', [AdminController::class, 'toggleStatus']);
        Route::post('/companies/{id}/extend-subscription', [AdminController::class, 'extendSubscription']);
        Route::delete('/companies/{id}', [AdminController::class, 'deleteCompany']);

        Route::get('/feature-requests', [AdminController::class, 'featureRequests']);
        Route::post('/feature-requests/{id}/approve', [AdminController::class, 'approveFeatureRequest']);
        Route::post('/feature-requests/{id}/reject', [AdminController::class, 'rejectFeatureRequest']);

        Route::get('/users', [AdminController::class, 'users']);
        Route::post('/users', [AdminController::class, 'createUser']);
        Route::put('/users/{id}', [AdminController::class, 'updateUser']);
        Route::delete('/users/{id}', [AdminController::class, 'deleteUser']);

        Route::get('/conversations', [AdminController::class, 'conversations']);
        Route::get('/conversations/{id}', [AdminController::class, 'conversationDetail']);
        Route::post('/conversations/{id}/toggle-pause', [AdminController::class, 'toggleConversationPause']);
        Route::post('/conversations/{id}/reset-context', [AdminController::class, 'resetConversationContext']);
        Route::delete('/conversations/{id}', [AdminController::class, 'deleteConversation']);

        Route::get('/notifications', [AdminController::class, 'notifications']);
        Route::post('/notifications', [AdminController::class, 'createNotification']);
        Route::post('/notifications/read-all', [AdminController::class, 'markAllNotificationsRead']);
        Route::post('/notifications/{id}/read', [AdminController::class, 'markNotificationRead']);
        Route::delete('/notifications/{id}', [AdminController::class, 'deleteNotification']);

        Route::get('/logs', [AdminController::class, 'logs']);
        Route::delete('/logs', [AdminController::class, 'clearLogs']);

        Route::get('/system-health', [AdminSystemHealthController::class, 'index']);
        Route::post('/system-health/test-gemini', [AdminSystemHealthController::class, 'testGemini']);
        Route::post('/system-health/waha/cleanup-failed', [AdminSystemHealthController::class, 'cleanupFailedWahaSessions']);
        Route::post('/system-health/waha/sessions/{session}/restart', [AdminSystemHealthController::class, 'restartWahaSession']);
        Route::delete('/system-health/waha/sessions/{session}', [AdminSystemHealthController::class, 'deleteWahaSession']);

        Route::get('/logs/tickets', [AdminLogFixController::class, 'index']);
        Route::get('/logs/tickets/{id}', [AdminLogFixController::class, 'show']);
        Route::post('/logs/tickets/analyze', [AdminLogFixController::class, 'analyze']);
        Route::post('/logs/tickets/{id}/reanalyze', [AdminLogFixController::class, 'reanalyze']);
        Route::post('/logs/tickets/{id}/approve', [AdminLogFixController::class, 'approveFix']);
        Route::post('/logs/tickets/{id}/merge', [AdminLogFixController::class, 'mergePr']);
        Route::post('/logs/tickets/{id}/reject', [AdminLogFixController::class, 'reject']);
        Route::delete('/logs/tickets/{id}', [AdminLogFixController::class, 'destroy']);

        Route::post('/simulator/send', [AdminController::class, 'simulatorSend']);
        Route::post('/simulator/reset', [AdminController::class, 'simulatorReset']);
    });

    // Company Portal Routes
    Route::prefix('company')->group(function () {
        Route::get('/dashboard', [CompanyController::class, 'dashboard']);
        Route::post('/switch', [CompanyController::class, 'switchCompany']);

        Route::get('/profile', [CompanyController::class, 'profile']);
        Route::put('/profile', [CompanyController::class, 'updateProfile']);
        Route::post('/knowledge/extract-schedule-images', [CompanyController::class, 'extractScheduleFromImages']);
        Route::post('/account/change-password', [CompanyController::class, 'changePassword']);
        Route::post('/account/renew-request', [CompanyController::class, 'requestSubscriptionRenewal']);
        Route::get('/account/users', [CompanyController::class, 'accountUsers']);
        Route::post('/account/users', [CompanyController::class, 'createAccountUser']);
        Route::put('/account/users/{id}/permissions', [CompanyController::class, 'updateAccountUserPermissions']);
        Route::delete('/account/users/{id}', [CompanyController::class, 'deleteAccountUser']);

        Route::get('/documents', [CompanyController::class, 'documents']);
        Route::post('/documents/upload', [CompanyController::class, 'uploadDocument']);
        Route::post('/documents/{id}/reparse', [CompanyController::class, 'reparseDocument']);
        Route::delete('/documents/{id}', [CompanyController::class, 'deleteDocument']);

        Route::get('/appointments', [CompanyController::class, 'appointments']);
        Route::get('/appointments/availability', [CompanyController::class, 'appointmentAvailability']);
        Route::post('/appointments', [CompanyController::class, 'createManualAppointment']);
        Route::get('/appointments/export-csv', [CompanyController::class, 'exportAppointmentsCsv']);
        Route::get('/appointments/{id}', [CompanyController::class, 'appointmentDetail']);
        Route::put('/appointments/{id}', [CompanyController::class, 'updateAppointment']);
        Route::post('/appointments/{id}/approve', [CompanyController::class, 'approveAppointment']);
        Route::post('/appointments/{id}/reject', [CompanyController::class, 'rejectAppointment']);
        Route::post('/appointments/{id}/cancel', [CompanyController::class, 'cancelAppointment']);
        Route::post('/appointments/{id}/complete', [CompanyController::class, 'completeAppointment']);
        Route::post('/appointments/sync-sheets', [CompanyController::class, 'syncAppointmentSheets']);
        Route::get('/entry-vouchers', [CompanyController::class, 'entryVouchers']);
        Route::post('/entry-vouchers/{id}/pay', [CompanyController::class, 'payEntryVoucher']);
        Route::get('/cashbox', [CompanyController::class, 'cashbox']);
        Route::post('/cashbox/transactions', [CompanyController::class, 'createCashboxTransaction']);

        Route::get('/booking-settings', [CompanyController::class, 'bookingSettings']);
        Route::put('/booking-settings', [CompanyController::class, 'updateBookingSettings']);
        Route::post('/booking-settings/sync-headers', [CompanyController::class, 'syncBookingHeaders']);

        Route::get('/clinic-doctors', [CompanyController::class, 'clinicDoctors']);
        Route::put('/clinic-doctors', [CompanyController::class, 'updateClinicDoctors']);
        Route::post('/doctors/{doctorId}/account', [DoctorPortalController::class, 'upsertDoctorAccount']);
        Route::get('/doctor-absences', [DoctorPortalController::class, 'adminIndex']);
        Route::post('/doctor-absences/{id}/acknowledge', [DoctorPortalController::class, 'adminAcknowledge']);
        Route::post('/doctor-absences/{id}/cancel', [DoctorPortalController::class, 'adminCancel']);

        // Dedicated Stadium Booking Management
        Route::get('/stadiums/config', [CompanyStadiumController::class, 'config']);
        Route::put('/stadiums/config', [CompanyStadiumController::class, 'updateConfig']);
        Route::get('/stadiums/grid', [CompanyStadiumController::class, 'grid']);
        Route::post('/stadiums/block-slot', [CompanyStadiumController::class, 'toggleBlock']);
        Route::get('/stadiums/bookings', [CompanyStadiumController::class, 'bookings']);
        Route::post('/stadiums/bookings', [CompanyStadiumController::class, 'createBooking']);
        Route::post('/stadiums/bookings/renew-group', [CompanyStadiumController::class, 'renewGroup']);
        Route::post('/stadiums/bookings/{id}/status', [CompanyStadiumController::class, 'updateBookingStatus']);

        // Dental Clinic Patients, Treatment Plans, Sessions & Attachments
        Route::get('/dental/patients', [CompanyDentalController::class, 'patients']);
        Route::post('/dental/patients', [CompanyDentalController::class, 'storePatient']);
        Route::get('/dental/patients/{id}', [CompanyDentalController::class, 'showPatient']);
        Route::put('/dental/patients/{id}', [CompanyDentalController::class, 'updatePatient']);
        Route::post('/dental/patients/{id}/plans', [CompanyDentalController::class, 'storePlan']);
        Route::post('/dental/plans/{planId}/sessions', [CompanyDentalController::class, 'storeSession']);
        Route::post('/dental/sessions/{sessionId}/attachments', [CompanyDentalController::class, 'uploadAttachment']);
        Route::delete('/dental/attachments/{attachmentId}', [CompanyDentalController::class, 'deleteAttachment']);

        Route::get('/conversations', [CompanyController::class, 'conversations']);
        Route::get('/conversations/{id}', [CompanyController::class, 'conversationDetail']);
        Route::post('/conversations/{id}/toggle-pause', [CompanyController::class, 'toggleConversationPause']);
        Route::post('/conversations/{id}/reset-context', [CompanyController::class, 'resetConversationContext']);

        Route::post('/simulator/send', [CompanyController::class, 'simulatorSend']);
        Route::post('/simulator/reset', [CompanyController::class, 'simulatorReset']);

        // Modular Features & Requests
        Route::get('/features', [CompanyModulesController::class, 'features']);
        Route::post('/features/request', [CompanyModulesController::class, 'requestFeature']);

        // Orders Module
        Route::get('/orders', [CompanyModulesController::class, 'orders']);
        Route::get('/orders/settings', [CompanyModulesController::class, 'orderSettings']);
        Route::put('/orders/settings', [CompanyModulesController::class, 'updateOrderSettings']);
        Route::post('/orders', [CompanyModulesController::class, 'createOrder']);
        Route::post('/orders/{id}/status', [CompanyModulesController::class, 'updateOrderStatus']);
        Route::delete('/orders/{id}', [CompanyModulesController::class, 'deleteOrder']);

        // Complaints Module
        Route::get('/complaints', [CompanyModulesController::class, 'complaints']);
        Route::get('/complaints/settings', [CompanyModulesController::class, 'complaintSettings']);
        Route::put('/complaints/settings', [CompanyModulesController::class, 'updateComplaintSettings']);
        Route::post('/complaints', [CompanyModulesController::class, 'createComplaint']);
        Route::post('/complaints/{id}/status', [CompanyModulesController::class, 'updateComplaintStatus']);
        Route::delete('/complaints/{id}', [CompanyModulesController::class, 'deleteComplaint']);

        // Leads Module
        Route::get('/leads', [CompanyModulesController::class, 'leads']);
        Route::post('/leads', [CompanyModulesController::class, 'createLead']);
        Route::put('/leads/{id}', [CompanyModulesController::class, 'updateLead']);
        Route::delete('/leads/{id}', [CompanyModulesController::class, 'deleteLead']);

        // Catalog Module
        Route::get('/catalog', [CompanyModulesController::class, 'catalog']);
        Route::get('/catalog/settings', [CompanyModulesController::class, 'catalogSettings']);
        Route::put('/catalog/settings', [CompanyModulesController::class, 'updateCatalogSettings']);
        Route::get('/catalog/customizations', [CompanyModulesController::class, 'catalogCustomizations']);
        Route::put('/catalog/customizations', [CompanyModulesController::class, 'updateCatalogCustomizations']);
        Route::post('/catalog/import/preview', [CompanyModulesController::class, 'previewCatalogImport']);
        Route::post('/catalog/import', [CompanyModulesController::class, 'confirmCatalogImport']);
        Route::post('/catalog', [CompanyModulesController::class, 'createCatalogItem']);
        Route::put('/catalog/{id}', [CompanyModulesController::class, 'updateCatalogItem']);
        Route::post('/catalog/{id}/image', [CompanyModulesController::class, 'uploadCatalogImage']);
        Route::post('/catalog/{id}/generate-caption', [CompanyModulesController::class, 'generateCatalogCaption']);
        Route::delete('/catalog/{id}', [CompanyModulesController::class, 'deleteCatalogItem']);

        // Reminders Module
        Route::get('/reminders', [CompanyModulesController::class, 'reminders']);
        Route::put('/reminders/settings', [CompanyModulesController::class, 'updateReminderSettings']);
        Route::post('/reminders/run-now', [CompanyModulesController::class, 'runRemindersNow']);

        // Feedback & Google Reviews Module
        Route::get('/feedback', [CompanyModulesController::class, 'feedback']);
        Route::put('/feedback/settings', [CompanyModulesController::class, 'updateFeedbackSettings']);
        Route::post('/feedback/request', [CompanyModulesController::class, 'sendFeedbackRequest']);
        Route::delete('/feedback/{id}', [CompanyModulesController::class, 'deleteFeedback']);

        // Buffer Multi-Channel Social Publishing Module (Stores & Enabled Companies)
        Route::prefix('buffer')->group(function () {
            Route::get('/', [CompanyBufferController::class, 'index']);
            Route::post('/connect', [CompanyBufferController::class, 'connect']);
            Route::post('/sync', [CompanyBufferController::class, 'sync']);
            Route::put('/settings', [CompanyBufferController::class, 'updateSettings']);
            Route::post('/disconnect', [CompanyBufferController::class, 'disconnect']);
            Route::post('/generate-caption', [CompanyBufferController::class, 'generateCaption']);
            Route::post('/upload-media', [CompanyBufferController::class, 'uploadMedia']);
            Route::post('/posts', [CompanyBufferController::class, 'createPost']);
            Route::post('/posts/{id}/retry', [CompanyBufferController::class, 'retryPost']);
            Route::delete('/posts/{id}', [CompanyBufferController::class, 'deletePost']);
            Route::get('/comments', [CompanyBufferController::class, 'comments']);
            Route::post('/comments/ai-reply', [CompanyBufferController::class, 'suggestCommentReply']);
            Route::post('/comments/reply', [CompanyBufferController::class, 'replyComment']);
            Route::post('/comments/dismiss', [CompanyBufferController::class, 'dismissComment']);
            Route::post('/comments/run-auto-reply', [CompanyBufferController::class, 'runAutoReplyNow']);
        });

        Route::prefix('channels')->group(function () {
            Route::get('/whatsapp', [CompanyChannelsController::class, 'whatsappStatus']);
            Route::post('/whatsapp/provider', [CompanyChannelsController::class, 'switchWhatsappProvider']);
            Route::post('/whatsapp/qr', [CompanyChannelsController::class, 'generateWhatsappQr']);
            Route::post('/whatsapp/check', [CompanyChannelsController::class, 'checkWhatsappConnection']);
            Route::post('/whatsapp/disconnect', [CompanyChannelsController::class, 'disconnectWhatsapp']);
            Route::put('/whatsapp/numbers', [CompanyChannelsController::class, 'saveWhatsappNumbers']);
            Route::post('/whatsapp/meta', [CompanyChannelsController::class, 'saveMetaCredentials']);
            Route::post('/whatsapp/test', [CompanyChannelsController::class, 'sendWhatsappTestMessage']);
            Route::post('/whatsapp/test-voice', [CompanyChannelsController::class, 'testVoiceNote']);

            Route::get('/instagram', [CompanyChannelsController::class, 'instagramStatus']);
            Route::post('/instagram/credentials', [CompanyChannelsController::class, 'saveInstagramCredentials']);
            Route::post('/instagram/disconnect', [CompanyChannelsController::class, 'disconnectInstagram']);
            Route::put('/instagram/comments', [CompanyChannelsController::class, 'saveInstagramComments']);
            Route::post('/instagram/simulate', [CompanyChannelsController::class, 'simulateInstagramReply']);
            Route::get('/instagram/posts', [CompanyChannelsController::class, 'instagramPosts']);
            Route::get('/instagram/analytics', [CompanyChannelsController::class, 'instagramAnalytics']);
            Route::post('/instagram/posts', [CompanyChannelsController::class, 'createInstagramPost']);
            Route::post('/instagram/posts/import', [CompanyChannelsController::class, 'importInstagramPosts']);
            Route::post('/instagram/posts/sync', [CompanyChannelsController::class, 'syncInstagramPosts']);
            Route::post('/instagram/upload-media', [CompanyChannelsController::class, 'uploadInstagramMedia']);
            Route::post('/instagram/resubscribe', [CompanyChannelsController::class, 'resubscribeInstagramWebhook']);
            Route::post('/instagram/posts/{id}/publish', [CompanyChannelsController::class, 'publishInstagramPostNow']);
            Route::post('/instagram/posts/{id}/republish', [CompanyChannelsController::class, 'republishInstagramPost']);
            Route::put('/instagram/posts/{id}', [CompanyChannelsController::class, 'updateInstagramPost']);
            Route::put('/instagram/posts/{id}/link-product', [CompanyChannelsController::class, 'linkInstagramPostProduct']);
            Route::get('/instagram/posts/{id}/comments', [CompanyChannelsController::class, 'instagramPostComments']);
            Route::post('/instagram/posts/{id}/comments/{commentId}/reply', [CompanyChannelsController::class, 'replyInstagramPostComment']);
            Route::post('/instagram/posts/{id}/comments/{commentId}/toggle-hide', [CompanyChannelsController::class, 'toggleHideInstagramPostComment']);
            Route::delete('/instagram/posts/{id}/comments/{commentId}', [CompanyChannelsController::class, 'deleteInstagramPostComment']);
            Route::delete('/instagram/posts/{id}', [CompanyChannelsController::class, 'deleteInstagramPost']);

            // SendPulse Instagram DM Bridge (Agency multi-store & per-store)
            Route::get('/instagram/sendpulse', [CompanyChannelsController::class, 'sendpulseStatus']);
            Route::post('/instagram/sendpulse/credentials', [CompanyChannelsController::class, 'saveSendpulseCredentials']);
            Route::post('/instagram/sendpulse/sync-bots', [CompanyChannelsController::class, 'syncSendpulseBots']);
            Route::post('/instagram/sendpulse/disconnect', [CompanyChannelsController::class, 'disconnectSendpulse']);
            Route::post('/instagram/sendpulse/simulate', [CompanyChannelsController::class, 'simulateSendpulseMessage']);

            Route::get('/messenger', [CompanyChannelsController::class, 'messengerStatus']);
            Route::post('/messenger/credentials', [CompanyChannelsController::class, 'saveMessengerCredentials']);
            Route::post('/messenger/disconnect', [CompanyChannelsController::class, 'disconnectMessenger']);
            Route::post('/messenger/resubscribe', [CompanyChannelsController::class, 'resubscribeMessengerWebhook']);
            Route::put('/messenger/comments', [CompanyChannelsController::class, 'saveMessengerComments']);
            Route::post('/messenger/simulate', [CompanyChannelsController::class, 'simulateMessengerReply']);

            // SendPulse Facebook Messenger DM Bridge (Agency multi-store & per-store)
            Route::get('/messenger/sendpulse', [CompanyChannelsController::class, 'sendpulseMessengerStatus']);
            Route::post('/messenger/sendpulse/credentials', [CompanyChannelsController::class, 'saveSendpulseMessengerCredentials']);
            Route::post('/messenger/sendpulse/sync-bots', [CompanyChannelsController::class, 'syncSendpulseMessengerBots']);
            Route::post('/messenger/sendpulse/disconnect', [CompanyChannelsController::class, 'disconnectSendpulseMessenger']);
            Route::post('/messenger/sendpulse/simulate', [CompanyChannelsController::class, 'simulateSendpulseMessengerMessage']);
        });
    });

    // Doctor Self-Service Portal (email + password authenticated doctor accounts)
    Route::prefix('doctor')->group(function () {
        Route::get('/dashboard', [DoctorPortalController::class, 'dashboard']);
        Route::post('/absences', [DoctorPortalController::class, 'submitAbsence']);
    });
});
