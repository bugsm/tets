<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BugReportController;
use App\Http\Controllers\Api\DataRequestController;
use App\Http\Controllers\Api\OpdController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\VulnerabilityTypeController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Public routes
Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    // Auth
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // Bug Reports (User)
    Route::apiResource('bug-reports', BugReportController::class);

    // Data Requests (User)
    Route::apiResource('data-requests', DataRequestController::class);
    Route::get('data-requests/{dataRequest}/download', [DataRequestController::class, 'download']);

    // Admin routes
    Route::middleware('admin')->prefix('admin')->group(function () {
        // Bug Reports Management
        Route::get('bug-reports', [BugReportController::class, 'adminIndex']);
        Route::patch('bug-reports/{bugReport}/status', [BugReportController::class, 'updateStatus']);
        Route::patch('bug-reports/{bugReport}/apresiasi', [BugReportController::class, 'updateApresiasi']);
        Route::get('bug-reports/export/{format}', [BugReportController::class, 'export']);

        // Data Requests Management
        Route::get('data-requests', [DataRequestController::class, 'adminIndex']);
        Route::patch('data-requests/{dataRequest}/status', [DataRequestController::class, 'updateStatus']);
        Route::post('data-requests/{dataRequest}/upload', [DataRequestController::class, 'uploadData']);
        Route::get('data-requests/export/{format}', [DataRequestController::class, 'export']);

        // Master Data
        Route::apiResource('opd', OpdController::class);
        Route::apiResource('applications', ApplicationController::class);
        Route::apiResource('vulnerability-types', VulnerabilityTypeController::class);
    });
});

// Public read-only
Route::get('/opd', [OpdController::class, 'index']);
Route::get('/applications', [ApplicationController::class, 'index']);
Route::get('/vulnerability-types', [VulnerabilityTypeController::class, 'index']);
