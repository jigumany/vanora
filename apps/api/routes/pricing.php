<?php

use App\Http\Controllers\Api\V1\Pricing\RateCardController;
use Illuminate\Support\Facades\Route;

Route::prefix('organisations/{organisation}')->middleware(['auth:sanctum', 'account.active', 'verified', 'tenant.organisation'])->group(function (): void {
    Route::get('rate-cards', [RateCardController::class, 'index']);
    Route::get('rate-card-options', [RateCardController::class, 'options']);
    Route::post('rate-cards', [RateCardController::class, 'store'])->middleware('throttle:30,1,rate-card-write');
    Route::put('rate-cards/{rateCard}', [RateCardController::class, 'update'])->middleware('throttle:30,1,rate-card-write');
    Route::post('rate-cards/{rateCard}/versions/{version}/preview', [RateCardController::class, 'preview'])->middleware('throttle:30,1,rate-card-preview');
    Route::post('rate-cards/{rateCard}/versions/{version}/publish', [RateCardController::class, 'publish'])->middleware('throttle:10,1,rate-card-publish');
    Route::post('rate-cards/{rateCard}/versions/{version}/retire', [RateCardController::class, 'retire'])->middleware('throttle:10,1,rate-card-retire');
});
