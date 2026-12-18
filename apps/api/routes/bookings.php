<?php

use App\Http\Controllers\Api\V1\Bookings\Amendments\OperationalAmendmentController;
use App\Http\Controllers\Api\V1\Bookings\BookingController;
use App\Http\Controllers\Api\V1\Bookings\Cancellation\BookingCancellationController;
use App\Http\Controllers\Api\V1\Bookings\Changes\BookingChangeOrderController;
use App\Http\Controllers\Api\V1\Bookings\Scheduling\BookingScheduleChangeController;
use App\Http\Controllers\Api\V1\Dispatch\DispatchController;
use App\Http\Controllers\Api\V1\Documents\CustomerDocumentController;
use App\Http\Controllers\Api\V1\Reservations\BookingReservationController;
use App\Http\Middleware\ResolveGuestQuoteRequest;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'account.active', 'verified'])->group(function (): void {
    Route::get('/bookings', [BookingController::class, 'customerIndex']);
    Route::get('/customer/bookings', [BookingController::class, 'customerIndex']);
    Route::get('/bookings/{booking}', [BookingController::class, 'customerShow']);
    Route::get('/bookings/{booking}/document', [CustomerDocumentController::class, 'bookingSummary'])->middleware('throttle:30,1,customer-document-download');
    Route::get('/bookings/{booking}/receipts/{entry}', [CustomerDocumentController::class, 'receipt'])->middleware('throttle:30,1,customer-receipt-download');
    Route::post('/bookings/{booking}/change-orders/{changeOrder}/accept', [BookingChangeOrderController::class, 'accept'])->middleware('throttle:10,1,booking-change-accept');
    Route::post('/bookings/{booking}/cancel', [BookingCancellationController::class, 'customer'])->middleware('throttle:5,1,booking-cancel');
    Route::post('/bookings/{booking}/schedule-requests', [BookingScheduleChangeController::class, 'customerRequest'])->middleware('throttle:5,1,booking-reschedule-request');
    Route::post('/bookings/{booking}/schedule-requests/{scheduleChange}/accept', [BookingScheduleChangeController::class, 'customerAccept'])->middleware('throttle:5,1,booking-reschedule-accept');
    Route::patch('/bookings/{booking}/operational-amendments', [OperationalAmendmentController::class, 'customer'])->middleware('throttle:10,1,booking-operational-amendment');
    Route::post('/quotations/{quotation}/booking', [BookingController::class, 'create'])->middleware('throttle:5,1,booking-create');
    Route::get('/driver/jobs', [DispatchController::class, 'driverJobs']);
    Route::post('/driver/jobs/{booking}/milestones', [DispatchController::class, 'milestone'])->middleware('throttle:30,1,driver-fulfilment-milestone');
    Route::post('/driver/jobs/{booking}/exceptions', [DispatchController::class, 'reportException'])->middleware('throttle:10,1,driver-operational-exception');
    Route::prefix('organisations/{organisation}')->middleware('tenant.organisation')->group(function (): void {
        Route::get('/bookings', [BookingController::class, 'index']);
        Route::get('/bookings/{booking}', [BookingController::class, 'show']);
        Route::get('/bookings/{booking}/change-orders', [BookingChangeOrderController::class, 'index']);
        Route::post('/bookings/{booking}/change-orders', [BookingChangeOrderController::class, 'issue'])->middleware('throttle:10,1,booking-change-issue');
        Route::post('/bookings/{booking}/cancel', [BookingCancellationController::class, 'provider'])->middleware('throttle:10,1,provider-booking-cancel');
        Route::patch('/bookings/{booking}/operational-amendments', [OperationalAmendmentController::class, 'provider'])->middleware('throttle:10,1,provider-booking-operational-amendment');
        Route::get('/dispatch', [BookingController::class, 'dispatchIndex']);
        Route::get('/dispatch/bookings/{booking}/candidates', [DispatchController::class, 'candidates']);
        Route::post('/bookings/{booking}/schedule', [BookingController::class, 'schedule'])->middleware('throttle:20,1,booking-schedule');
        Route::get('/bookings/{booking}/schedule-requests', [BookingScheduleChangeController::class, 'index']);
        Route::post('/bookings/{booking}/duration-estimate', [BookingController::class, 'estimateDuration'])->middleware('throttle:10,1,booking-duration-estimate');
        Route::post('/bookings/{booking}/schedule-requests/{scheduleChange}/propose', [BookingScheduleChangeController::class, 'propose'])->middleware('throttle:10,1,booking-reschedule-propose');
        Route::post('/bookings/{booking}/allocate', [DispatchController::class, 'allocate'])->middleware('throttle:20,1,booking-allocation');
        Route::post('/bookings/{booking}/reservation-holds', [BookingReservationController::class, 'hold'])->middleware('throttle:20,1,booking-reservation-hold');
        Route::post('/bookings/{booking}/reservation-holds/{group}/confirm', [BookingReservationController::class, 'confirm'])->middleware('throttle:20,1,booking-reservation-confirm');
        Route::post('/bookings/{booking}/reservation-holds/{group}/release', [BookingReservationController::class, 'release'])->middleware('throttle:20,1,booking-reservation-release');
        Route::post('/bookings/{booking}/exceptions/{exception}/resolve', [DispatchController::class, 'resolveException'])->middleware('throttle:20,1,booking-exception-resolution');
    });
});

Route::post('/guest/quote-requests/{request}/quotations/{quotation}/booking', [BookingController::class, 'createGuest'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:3,1,guest-booking-create']);
Route::get('/guest/quote-requests/{request}/booking', [BookingController::class, 'guestShow'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:20,1,guest-booking-access']);
Route::get('/guest/quote-requests/{request}/bookings/{booking}/document', [CustomerDocumentController::class, 'guestBookingSummary'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:20,1,guest-document-download']);
Route::get('/guest/quote-requests/{request}/bookings/{booking}/receipts/{entry}', [CustomerDocumentController::class, 'guestReceipt'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:20,1,guest-receipt-download']);
Route::post('/guest/quote-requests/{request}/bookings/{booking}/change-orders/{changeOrder}/accept', [BookingChangeOrderController::class, 'acceptGuest'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:5,1,guest-booking-change-accept']);
Route::post('/guest/quote-requests/{request}/bookings/{booking}/cancel', [BookingCancellationController::class, 'guest'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:3,1,guest-booking-cancel']);
Route::post('/guest/quote-requests/{request}/bookings/{booking}/schedule-requests', [BookingScheduleChangeController::class, 'guestRequest'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:3,1,guest-booking-reschedule-request']);
Route::post('/guest/quote-requests/{request}/bookings/{booking}/schedule-requests/{scheduleChange}/accept', [BookingScheduleChangeController::class, 'guestAccept'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:5,1,guest-booking-reschedule-accept']);
Route::patch('/guest/quote-requests/{request}/bookings/{booking}/operational-amendments', [OperationalAmendmentController::class, 'guest'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:5,1,guest-booking-operational-amendment']);
