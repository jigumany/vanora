<?php

use App\Http\Controllers\Api\V1\Availability\AvailabilityController;
use Illuminate\Support\Facades\Route;

Route::prefix('availability/{resourceType}/{resource}')->whereIn('resourceType', ['organisation', 'depot', 'vehicle', 'workforce'])->group(function (): void {
    Route::get('schedules', [AvailabilityController::class, 'schedules']);
    Route::post('schedules', [AvailabilityController::class, 'saveSchedule']);
    Route::put('schedules/{schedule}', [AvailabilityController::class, 'saveSchedule']);
    Route::get('exceptions', [AvailabilityController::class, 'exceptions']);
    Route::post('exceptions', [AvailabilityController::class, 'addException']);
    Route::delete('exceptions/{exception}', [AvailabilityController::class, 'removeException']);
    Route::post('check', [AvailabilityController::class, 'check'])->middleware('throttle:30,1,availability-check');
});
