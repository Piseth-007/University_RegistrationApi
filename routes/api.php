<?php

use App\Http\Controllers\Api\AdminDocumentVerificationController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\ApplicationDocumentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FacultyController;
use App\Http\Controllers\Api\MajorController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('google', [AuthController::class, 'redirectToGoogle']);
    Route::get('google/callback', [AuthController::class, 'handleGoogleCallback']);
});

Route::middleware('auth:sanctum')->prefix('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
});

// Public Academic Catalog
Route::get('/faculties', [FacultyController::class, 'index']);
Route::get('/faculties/{faculty}', [FacultyController::class, 'show']);
Route::get('/majors', [MajorController::class, 'index']);
Route::get('/majors/{major}', [MajorController::class, 'show']);

// Student Applications
Route::middleware(['auth:sanctum', 'role:student'])->prefix('applications')->group(function () {
    Route::get('/', [ApplicationController::class, 'index']);
    Route::post('/', [ApplicationController::class, 'store']);
    Route::get('/current', [ApplicationController::class, 'current']);
    Route::get('/{application}', [ApplicationController::class, 'show']);
    Route::put('/{application}/personal-info', [ApplicationController::class, 'updatePersonalInfo']);
    Route::put('/{application}/academic-background', [ApplicationController::class, 'updateAcademicBackground']);
    Route::put('/{application}/program', [ApplicationController::class, 'updateProgram']);
    Route::post('/{application}/submit', [ApplicationController::class, 'submit']);
    Route::get('/{application}/status', [ApplicationController::class, 'status']);

    // Student Application Documents
    Route::get('/{application}/documents', [ApplicationDocumentController::class, 'index']);
    Route::post('/{application}/documents', [ApplicationDocumentController::class, 'store']);
    Route::get('/{application}/documents/{document}/download', [ApplicationDocumentController::class, 'download']);
    Route::delete('/{application}/documents/{document}', [ApplicationDocumentController::class, 'destroy']);
});

// Admin & Staff Management
Route::middleware(['auth:sanctum', 'role:admin,staff'])->prefix('admin')->group(function () {
    Route::apiResource('faculties', FacultyController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('majors', MajorController::class)->only(['store', 'update', 'destroy']);

    // Officer Document Verification
    Route::get('/documents', [AdminDocumentVerificationController::class, 'index']);
    Route::get('/documents/{document}', [AdminDocumentVerificationController::class, 'show']);
    Route::get('/documents/{document}/download', [AdminDocumentVerificationController::class, 'download']);
    Route::patch('/documents/{document}/verify', [AdminDocumentVerificationController::class, 'verify']);
});
