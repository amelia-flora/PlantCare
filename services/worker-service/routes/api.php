<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\NotificationController;
use App\Http\Middleware\VerifyTokenMiddleware;
use Illuminate\Support\Facades\Route;

Route::get('health', HealthController::class);
Route::get('monitor/status', MonitorController::class);

Route::middleware(VerifyTokenMiddleware::class)->group(function () {
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::patch('notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::get('notifications/preferences', [NotificationController::class, 'preferences']);
    Route::put('notifications/preferences', [NotificationController::class, 'updatePreferences']);
    Route::get('reminders', [NotificationController::class, 'reminders']);
});

Route::middleware(VerifyTokenMiddleware::class.':admin')->group(function () {
    Route::get('audit-logs', [AdminController::class, 'auditLogs']);
    Route::get('admin/dlq', [AdminController::class, 'dlq']);
    Route::post('admin/dlq/{uuid}/retry', [AdminController::class, 'retry'])->whereUuid('uuid');
});
