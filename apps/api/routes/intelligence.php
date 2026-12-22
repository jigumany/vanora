<?php

use App\Http\Controllers\Api\V1\Intelligence\InventoryAnalysisController;
use App\Http\Controllers\Api\V1\Intelligence\PlatformIntelligenceController;
use App\Http\Controllers\Api\V1\Intelligence\ProviderInventoryReviewController;
use App\Http\Controllers\Api\V1\Intelligence\QuoteImageController;
use App\Http\Middleware\ResolveGuestQuoteRequest;
use Illuminate\Support\Facades\Route;

Route::prefix('guest/quote-requests/{request}')->middleware([ResolveGuestQuoteRequest::class, 'throttle:20,1,guest-intelligence'])->group(function (): void {
    Route::get('images', [QuoteImageController::class, 'index']);
    Route::post('images', [QuoteImageController::class, 'store'])->middleware('throttle:10,1,guest-intelligence-image-upload');
    Route::get('images/{image}/preview', [QuoteImageController::class, 'preview']);
    Route::delete('images/{image}', [QuoteImageController::class, 'destroy'])->middleware('throttle:10,1,guest-intelligence-image-delete');
    Route::post('inventory-analyses', [InventoryAnalysisController::class, 'start'])->middleware('throttle:3,1,guest-intelligence-analysis');
    Route::get('inventory-analyses/{analysis}', [InventoryAnalysisController::class, 'show']);
    Route::patch('inventory-analyses/{analysis}/suggestions/{suggestion}', [InventoryAnalysisController::class, 'updateSuggestion'])->middleware('throttle:30,1,guest-intelligence-suggestion');
    Route::post('inventory-analyses/{analysis}/confirm', [InventoryAnalysisController::class, 'confirm'])->middleware('throttle:5,1,guest-intelligence-confirm');
    Route::post('inventory-analyses/{analysis}/cancel', [InventoryAnalysisController::class, 'cancel']);
});

Route::middleware(['auth:sanctum', 'account.active', 'verified'])->group(function (): void {
    Route::prefix('quote-requests/{request}')->group(function (): void {
        Route::get('images', [QuoteImageController::class, 'index']);
        Route::post('images', [QuoteImageController::class, 'store'])->middleware('throttle:10,1,customer-intelligence-image-upload');
        Route::get('images/{image}/preview', [QuoteImageController::class, 'preview']);
        Route::delete('images/{image}', [QuoteImageController::class, 'destroy'])->middleware('throttle:10,1,customer-intelligence-image-delete');
        Route::post('inventory-analyses', [InventoryAnalysisController::class, 'start'])->middleware('throttle:3,1,customer-intelligence-analysis');
        Route::get('inventory-analyses/{analysis}', [InventoryAnalysisController::class, 'show']);
        Route::patch('inventory-analyses/{analysis}/suggestions/{suggestion}', [InventoryAnalysisController::class, 'updateSuggestion'])->middleware('throttle:30,1,customer-intelligence-suggestion');
        Route::post('inventory-analyses/{analysis}/confirm', [InventoryAnalysisController::class, 'confirm'])->middleware('throttle:5,1,customer-intelligence-confirm');
        Route::post('inventory-analyses/{analysis}/cancel', [InventoryAnalysisController::class, 'cancel']);
    });

    Route::prefix('organisations/{organisation}')->middleware('tenant.organisation')->group(function (): void {
        Route::prefix('quote-requests/{quote}')->group(function (): void {
            Route::get('images', [QuoteImageController::class, 'index']);
            Route::post('images', [QuoteImageController::class, 'store'])->middleware('throttle:10,1,provider-intelligence-image-upload');
            Route::get('images/{image}/preview', [QuoteImageController::class, 'preview']);
            Route::delete('images/{image}', [QuoteImageController::class, 'destroy'])->middleware('throttle:10,1,provider-intelligence-image-delete');
            Route::post('inventory-analyses', [InventoryAnalysisController::class, 'start'])->middleware('throttle:3,1,provider-intelligence-analysis');
            Route::get('inventory-analyses/{analysis}', [InventoryAnalysisController::class, 'show']);
            Route::post('inventory-analyses/{analysis}/retry', [InventoryAnalysisController::class, 'retry'])->middleware('throttle:3,1,provider-intelligence-retry');
            Route::patch('inventory-analyses/{analysis}/suggestions/{suggestion}', [ProviderInventoryReviewController::class, 'updateSuggestion'])->middleware('throttle:30,1,provider-intelligence-review');
            Route::post('inventory-analyses/{analysis}/confirm', [ProviderInventoryReviewController::class, 'confirm'])->middleware('throttle:10,1,provider-intelligence-confirm');
        });
    });

    Route::prefix('platform')->middleware(['platform.mfa'])->group(function (): void {
        Route::get('intelligence/summary', [PlatformIntelligenceController::class, 'summary']);
        Route::get('intelligence/failures', [PlatformIntelligenceController::class, 'failures']);
        Route::get('intelligence/organisations', [PlatformIntelligenceController::class, 'organisations']);
        Route::get('intelligence/catalogue-aliases', [PlatformIntelligenceController::class, 'aliases']);
        Route::post('intelligence/catalogue-aliases', [PlatformIntelligenceController::class, 'createAlias'])->middleware('throttle:20,1,platform-intelligence-alias-write');
        Route::delete('intelligence/catalogue-aliases/{alias}', [PlatformIntelligenceController::class, 'deleteAlias'])->middleware('throttle:20,1,platform-intelligence-alias-write');
    });
});
