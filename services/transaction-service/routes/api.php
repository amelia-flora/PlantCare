<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\PlantController;
use App\Http\Controllers\ScheduleController;
use App\Http\Middleware\IdempotencyMiddleware;
use App\Http\Middleware\InternalKeyMiddleware;
use App\Http\Middleware\VerifyTokenMiddleware;
use Illuminate\Support\Facades\Route;

Route::get('health', HealthController::class);

Route::middleware(InternalKeyMiddleware::class)->get('internal/schedules/due', [ScheduleController::class, 'due']);

Route::middleware(VerifyTokenMiddleware::class)->whereNumber('id')->group(function () {
    Route::get('dashboard/summary', DashboardController::class);

    Route::get('plants', [PlantController::class, 'index']);
    Route::post('plants', [PlantController::class, 'store'])->middleware(IdempotencyMiddleware::class);
    Route::get('plants/{id}', [PlantController::class, 'show']);
    Route::put('plants/{id}', [PlantController::class, 'update']);
    Route::delete('plants/{id}', [PlantController::class, 'destroy']);

    Route::get('schedules', [ScheduleController::class, 'index']);
    Route::put('schedules/{id}', [ScheduleController::class, 'update']);
    Route::post('schedules/{id}/complete', [ScheduleController::class, 'complete'])->middleware(IdempotencyMiddleware::class);
    Route::post('schedules/{id}/undo', [ScheduleController::class, 'undo']);

    Route::get('history', [HistoryController::class, 'index']);
    Route::post('history', [HistoryController::class, 'store'])->middleware(IdempotencyMiddleware::class);
    Route::put('history/{id}', [HistoryController::class, 'update']);
    Route::delete('history/{id}', [HistoryController::class, 'destroy']);
});
