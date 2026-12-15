<?php

use App\Http\Controllers\Api\AdminApplicationController;
use App\Http\Controllers\Api\AdminAuditLogController;
use App\Http\Controllers\Api\AdminDocumentVerificationController;
use App\Http\Controllers\Api\AdminExaminationController;
use App\Http\Controllers\Api\AdminReportController;
use App\Http\Controllers\Api\AdminSettingController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\ApplicationDocumentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ContactInquiryController;
use App\Http\Controllers\Api\ExaminationController;
use App\Http\Controllers\Api\FacultyController;
use App\Http\Controllers\Api\MajorController;
use App\Http\Controllers\Api\NewsArticleController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SupportTicketController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:10,1');
    Route::post('/verify-reset-otp', [AuthController::class, 'verifyResetOtp'])->middleware('throttle:10,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    Route::get('google', [AuthController::class, 'redirectToGoogle']);
    Route::get('google/callback', [AuthController::class, 'handleGoogleCallback']);
    Route::get('telegram/config', [AuthController::class, 'telegramConfig']);
    Route::match(['get', 'post'], 'telegram/callback', [AuthController::class, 'handleTelegramCallback'])
        ->middleware('throttle:15,1');
});

Route::middleware('auth:sanctum')->prefix('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
});

// Authenticated User Profile & Settings
Route::middleware('auth:sanctum')->prefix('profile')->group(function () {
    Route::get('/', [ProfileController::class, 'show']);
    Route::put('/', [ProfileController::class, 'update']);
    Route::post('/avatar', [ProfileController::class, 'uploadAvatar']);
    Route::put('/password', [ProfileController::class, 'changePassword']);
});

// Publicly accessible user avatar image stream
Route::get('/avatars/{user}', [ProfileController::class, 'showAvatar']);

// Authenticated Student Support Tickets
Route::middleware('auth:sanctum')->prefix('support-tickets')->group(function () {
    Route::get('/', [SupportTicketController::class, 'index']);
    Route::post('/', [SupportTicketController::class, 'store']);
    Route::get('/{ticket}', [SupportTicketController::class, 'show']);
});

// Authenticated Portal Notifications (Students, Staff, Admins)
Route::middleware('auth:sanctum')->prefix('notifications')->group(function () {
    Route::get('/', [NotificationController::class, 'index']);
    Route::patch('/read-all', [NotificationController::class, 'markAllRead']);
    Route::get('/{notification}', [NotificationController::class, 'show']);
    Route::patch('/{notification}/read', [NotificationController::class, 'markRead']);
    Route::delete('/{notification}', [NotificationController::class, 'destroy']);
});

// Public Academic Catalog
Route::get('/faculties', [FacultyController::class, 'index']);
Route::get('/faculties/{faculty}', [FacultyController::class, 'show']);
Route::get('/majors', [MajorController::class, 'index']);
Route::get('/majors/{major}', [MajorController::class, 'show']);

// Public Published Examination Results
Route::get('/results', [ExaminationController::class, 'publicResults']);

// Public News & Contact Inquiry
Route::get('/news', [NewsArticleController::class, 'index']);
Route::get('/news/{article:slug}', [NewsArticleController::class, 'show']);
Route::post('/contact', [ContactInquiryController::class, 'store'])->middleware('throttle:10,1');

// Student Applications
Route::middleware(['auth:sanctum', 'role:student'])->prefix('applications')->group(function () {
    Route::get('/', [ApplicationController::class, 'index']);
    Route::post('/', [ApplicationController::class, 'store']);
    Route::get('/current', [ApplicationController::class, 'current']);
    Route::get('/{application}', [ApplicationController::class, 'show']);
    Route::put('/{application}/personal-info', [ApplicationController::class, 'updatePersonalInfo']);
    Route::put('/{application}/academic-background', [ApplicationController::class, 'updateAcademicBackground']);
    Route::put('/{application}/program', [ApplicationController::class, 'updateProgram']);
    Route::put('/{application}/payment', [ApplicationController::class, 'updatePayment']);
    Route::get('/{application}/khqr', [ApplicationController::class, 'generateKhqr']);
    Route::post('/{application}/khqr/verify', [ApplicationController::class, 'verifyKhqr'])->middleware('throttle:15,1');
    Route::post('/{application}/submit', [ApplicationController::class, 'submit']);
    Route::get('/{application}/status', [ApplicationController::class, 'status']);

    // Student Application Documents
    Route::get('/{application}/documents', [ApplicationDocumentController::class, 'index']);
    Route::post('/{application}/documents', [ApplicationDocumentController::class, 'store']);
    Route::get('/{application}/documents/{document}/download', [ApplicationDocumentController::class, 'download']);
    Route::delete('/{application}/documents/{document}', [ApplicationDocumentController::class, 'destroy']);

    // Student Entrance Examination & Results
    Route::get('/{application}/examination', [ExaminationController::class, 'studentExamination']);
    Route::get('/{application}/examination-result', [ExaminationController::class, 'studentResult']);
});

// Admin & Staff Management
Route::middleware(['auth:sanctum', 'role:admin,staff'])->prefix('admin')->group(function () {
    Route::apiResource('faculties', FacultyController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('majors', MajorController::class)->only(['store', 'update', 'destroy']);

    // Officer Dashboard
    Route::get('/dashboard', [AdminApplicationController::class, 'dashboard']);

    // Officer Application Management & Admission Decisions
    Route::get('/applications', [AdminApplicationController::class, 'index']);
    Route::get('/applications/{application}', [AdminApplicationController::class, 'show']);
    Route::patch('/applications/{application}/review', [AdminApplicationController::class, 'startReview']);
    Route::patch('/applications/{application}/request-correction', [AdminApplicationController::class, 'requestCorrection']);
    Route::patch('/applications/{application}/decision', [AdminApplicationController::class, 'decide']);

    // Officer Document Verification
    Route::get('/documents', [AdminDocumentVerificationController::class, 'index']);
    Route::get('/documents/{document}', [AdminDocumentVerificationController::class, 'show']);
    Route::get('/documents/{document}/download', [AdminDocumentVerificationController::class, 'download']);
    Route::patch('/documents/{document}/verify', [AdminDocumentVerificationController::class, 'verify']);

    // University Announcement Broadcasts
    Route::post('/notifications/announcements', [NotificationController::class, 'broadcastAnnouncement']);

    // Entrance Examination & Results Management
    Route::get('/examinations', [AdminExaminationController::class, 'index']);
    Route::post('/examinations', [AdminExaminationController::class, 'store']);
    Route::get('/examinations/{examination}', [AdminExaminationController::class, 'show']);
    Route::get('/examinations/{examination}/assignments', [AdminExaminationController::class, 'assignments']);
    Route::put('/examinations/{examination}', [AdminExaminationController::class, 'update']);
    Route::delete('/examinations/{examination}', [AdminExaminationController::class, 'destroy']);
    Route::post('/examinations/{examination}/assign', [AdminExaminationController::class, 'assign']);
    Route::put('/examination-assignments/{assignment}/scores', [AdminExaminationController::class, 'recordScores']);
    Route::post('/examinations/{examination}/publish-results', [AdminExaminationController::class, 'publishResults']);

    // University Reports & Analytics
    Route::get('/reports', [AdminReportController::class, 'index']);

    // Contact Inquiries, Support Tickets & News CMS
    Route::get('/contact-inquiries', [ContactInquiryController::class, 'adminIndex']);
    Route::patch('/contact-inquiries/{inquiry}', [ContactInquiryController::class, 'adminUpdate']);
    Route::get('/support-tickets', [SupportTicketController::class, 'adminIndex']);
    Route::patch('/support-tickets/{ticket}', [SupportTicketController::class, 'adminReply']);
    Route::post('/news', [NewsArticleController::class, 'store']);
    Route::put('/news/{article}', [NewsArticleController::class, 'update']);
    Route::delete('/news/{article}', [NewsArticleController::class, 'destroy']);
});

// System Administrator Only Management
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    // Staff & Student Users Management
    Route::get('/users', [AdminUserController::class, 'index']);
    Route::post('/users', [AdminUserController::class, 'store']);
    Route::get('/users/{user}', [AdminUserController::class, 'show']);
    Route::put('/users/{user}', [AdminUserController::class, 'update']);
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy']);

    // Intake & System Settings
    Route::get('/settings', [AdminSettingController::class, 'show']);
    Route::put('/settings', [AdminSettingController::class, 'update']);

    // System Audit Logs
    Route::get('/audit-logs', [AdminAuditLogController::class, 'index']);
});
