<?php

use App\Http\Controllers\Api\V1\Documents\CustomerDocumentController;
use App\Http\Controllers\Api\V1\Quotations\CustomerQuotationController;
use App\Http\Controllers\Api\V1\Quotations\OrganisationQuotationController;
use App\Http\Controllers\Api\V1\Routing\ManualRouteController;
use App\Http\Middleware\ResolveGuestQuoteRequest;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'account.active', 'verified'])->group(function (): void {
    Route::prefix('organisations/{organisation}')->middleware('tenant.organisation')->group(function (): void {
        Route::get('quotations', [OrganisationQuotationController::class, 'index']);
        Route::post('quote-requests/{quoteRequest}/quotations', [OrganisationQuotationController::class, 'store'])->middleware('throttle:20,1,quotation-create');
        Route::post('quote-requests/{quoteRequest}/routes/manual', [ManualRouteController::class, 'store'])->middleware('throttle:10,1,manual-route-input');
        Route::get('quotations/{quotation}', [OrganisationQuotationController::class, 'show']);
        Route::get('quotations/{quotation}/document', [CustomerDocumentController::class, 'providerQuotation'])
            ->middleware('throttle:30,1,provider-quotation-download');
        Route::post('quotations/{quotation}/calculate', [OrganisationQuotationController::class, 'calculate'])->middleware('throttle:20,1,quotation-calculate');
        Route::post('quotations/{quotation}/pricing-adjustments', [OrganisationQuotationController::class, 'adjustPricing'])->middleware('throttle:10,1,quotation-pricing-adjustment');
        Route::post('quotations/{quotation}/manual-price', [OrganisationQuotationController::class, 'manualPrice'])->middleware('throttle:10,1,quotation-manual-price');
        Route::post('quotations/{quotation}/resolve-review', [OrganisationQuotationController::class, 'resolveReview'])->middleware('throttle:10,1,quotation-review-resolution');
        Route::post('quotations/{quotation}/issue', [OrganisationQuotationController::class, 'issue'])->middleware('throttle:20,1,quotation-issue');
        Route::post('quotations/{quotation}/revise', [OrganisationQuotationController::class, 'revise'])->middleware('throttle:20,1,quotation-revise');
        Route::post('quotations/{quotation}/withdraw', [OrganisationQuotationController::class, 'withdraw'])->middleware('throttle:20,1,quotation-withdraw');
    });

    Route::get('quotations/{quotation}', [CustomerQuotationController::class, 'show']);
    Route::get('customer/quotations', [CustomerQuotationController::class, 'indexForAllCustomerRequests']);
    Route::get('quote-requests/{request}/quotations', [CustomerQuotationController::class, 'indexForCustomer']);
    Route::get('quotations/{quotation}/document', [CustomerDocumentController::class, 'quotation'])->middleware('throttle:30,1,customer-document-download');
    Route::post('quotations/{quotation}/accept', [CustomerQuotationController::class, 'accept'])->middleware('throttle:10,1,quotation-customer-accept');
    Route::post('quotations/{quotation}/reject', [CustomerQuotationController::class, 'reject'])->middleware('throttle:10,1,quotation-customer-reject');
});

Route::get('guest/quote-requests/{request}/quotations', [CustomerQuotationController::class, 'indexGuest'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:20,1,guest-quotation-access']);

Route::get('guest/quote-requests/{request}/quotations/{quotation}/document', [CustomerDocumentController::class, 'guestQuotation'])
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:20,1,guest-document-download']);

Route::prefix('guest/quote-requests/{request}/quotations/{quotation}')
    ->middleware([ResolveGuestQuoteRequest::class, 'throttle:20,1,guest-quotation-access'])
    ->group(function (): void {
        Route::get('/', [CustomerQuotationController::class, 'showGuest']);
        Route::post('/accept', [CustomerQuotationController::class, 'acceptGuest'])->middleware('throttle:5,1,guest-quotation-accept');
        Route::post('/reject', [CustomerQuotationController::class, 'rejectGuest'])->middleware('throttle:5,1,guest-quotation-reject');
    });
