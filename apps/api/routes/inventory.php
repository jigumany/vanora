<?php

use App\Http\Controllers\Api\V1\Inventory\ClaimQuoteRequestController;
use App\Http\Controllers\Api\V1\Inventory\CustomerQuoteRequestController;
use App\Http\Controllers\Api\V1\Inventory\GuestQuoteRequestController;
use App\Http\Controllers\Api\V1\Inventory\InventoryCatalogueController;
use App\Http\Controllers\Api\V1\Inventory\InventoryVariantController;
use App\Http\Controllers\Api\V1\Inventory\ProviderQuoteRequestController;
use App\Http\Controllers\Api\V1\Inventory\QuoteProviderController;
use App\Http\Controllers\Api\V1\Inventory\QuoteRequestController;
use App\Http\Controllers\Api\V1\Inventory\QuoteRequestInventoryController;
use App\Http\Controllers\Api\V1\Inventory\VerifyQuoteRequestContactController;
use App\Http\Middleware\ResolveGuestQuoteRequest;
use Illuminate\Support\Facades\Route;

Route::get('quote-providers/{provider}', [QuoteProviderController::class, 'show'])
    ->middleware('throttle:30,1,quote-provider-lookup');
Route::get('quote-providers', [QuoteProviderController::class, 'index'])
    ->middleware('throttle:30,1,quote-provider-lookup');
Route::get('catalogues/inventory', [InventoryCatalogueController::class, 'index']);

Route::middleware(['auth:sanctum', 'account.active', 'verified'])->group(function (): void {
    Route::get('quote-requests/{request}', [CustomerQuoteRequestController::class, 'show']);
    Route::prefix('platform')->middleware('platform.mfa')->group(function (): void {
        Route::get('inventory', [InventoryCatalogueController::class, 'platform']);
        Route::post('inventory/categories', [InventoryCatalogueController::class, 'createCategory'])->middleware('throttle:20,1,inventory-catalogue-write');
        Route::patch('inventory/categories/{category}', [InventoryCatalogueController::class, 'updateCategory'])->middleware('throttle:30,1,inventory-catalogue-write');
        Route::post('inventory/items', [InventoryCatalogueController::class, 'create'])->middleware('throttle:30,1,inventory-catalogue-write');
        Route::patch('inventory/items/{item}', [InventoryCatalogueController::class, 'update'])->middleware('throttle:30,1,inventory-catalogue-write');
        Route::post('inventory/items/{item}/variants', [InventoryVariantController::class, 'store'])->middleware('throttle:30,1,inventory-catalogue-write');
        Route::patch('inventory/variants/{variant}', [InventoryVariantController::class, 'update'])->middleware('throttle:30,1,inventory-catalogue-write');
    });
    Route::prefix('organisations/{organisation}')->middleware('tenant.organisation')->group(function (): void {
        Route::post('quote-requests', [QuoteRequestController::class, 'store'])->middleware('throttle:10,1,quote-request-create');
        Route::get('quote-requests', [ProviderQuoteRequestController::class, 'index']);
        Route::get('quote-requests/{quote}', [ProviderQuoteRequestController::class, 'show']);
        Route::post('quote-requests/{quote}/items', [QuoteRequestInventoryController::class, 'add'])->middleware('throttle:30,1,inventory-item-write');
        Route::patch('quote-requests/{quote}/items/{item}', [QuoteRequestInventoryController::class, 'update'])->middleware('throttle:30,1,inventory-item-write');
        Route::delete('quote-requests/{quote}/items/{item}', [QuoteRequestInventoryController::class, 'delete'])->middleware('throttle:30,1,inventory-item-write');
        Route::post('quote-requests/{quote}/confirm-inventory', [QuoteRequestInventoryController::class, 'confirm'])->middleware('throttle:10,1,inventory-confirm');
    });
});

Route::post('quote-requests', [QuoteRequestController::class, 'createGuest'])->middleware('throttle:10,1,guest-quote-request-create');
Route::post('guest/quote-request/verify', [VerifyQuoteRequestContactController::class, '__invoke'])->middleware('throttle:6,1,quote-request-verify');
Route::post('guest/quote-request/resend-verification', [VerifyQuoteRequestContactController::class, 'resend'])->middleware('throttle:3,1,quote-request-verification-resend');
Route::prefix('guest/quote-requests/{request}')->middleware([ResolveGuestQuoteRequest::class, 'throttle:20,1,guest-quote-request'])->group(function (): void {
    Route::get('/', [GuestQuoteRequestController::class, 'show']);
    Route::post('items', [QuoteRequestInventoryController::class, 'add'])->middleware('throttle:20,1,guest-inventory-item-write');
    Route::patch('items/{item}', [QuoteRequestInventoryController::class, 'update'])->middleware('throttle:20,1,guest-inventory-item-write');
    Route::delete('items/{item}', [QuoteRequestInventoryController::class, 'delete'])->middleware('throttle:20,1,guest-inventory-item-write');
    Route::post('confirm-inventory', [QuoteRequestInventoryController::class, 'confirm'])->middleware('throttle:10,1,guest-inventory-confirm');
    Route::post('claim', [ClaimQuoteRequestController::class, '__invoke'])->middleware(['auth:sanctum', 'account.active', 'verified', 'throttle:5,1,guest-request-claim']);
});
