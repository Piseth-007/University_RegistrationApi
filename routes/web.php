<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'University Registration System API',
    ]);
});

Route::get('/api/auth/google/callback', [AuthController::class, 'handleGoogleCallback']);
Route::get('/api/auth/telegram/callback', [AuthController::class, 'handleTelegramCallback']);
