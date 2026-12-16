<?php

use App\Http\Controllers\Api\V1\Payments\BookingPaymentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'account.active', 'verified'])->prefix('organisations/{organisation}')->middleware('tenant.organisation')->group(function (): void {
    Route::get('/bookings/{booking}/financial-entries', [BookingPaymentController::class, 'index']);
    Route::post('/bookings/{booking}/financial-entries', [BookingPaymentController::class, 'store'])->middleware('throttle:20,1,booking-financial-entry');
});
