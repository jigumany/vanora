<?php

use App\Http\Controllers\Api\V1\Inventory\QuoteRequestController;
use App\Http\Controllers\Api\V1\Websites\PublicContactEnquiryController;
use App\Http\Controllers\Api\V1\Websites\PublicQuoteEstimateController;
use App\Http\Controllers\Api\V1\Websites\PublicWebsiteAvailabilityController;
use App\Http\Controllers\Api\V1\Websites\PublicWebsiteCoverageController;
use App\Http\Controllers\Api\V1\Websites\WebsiteController;
use App\Http\Controllers\Api\V1\Websites\WebsiteMediaController;
use Illuminate\Support\Facades\Route;

Route::get('public/websites/resolve', [WebsiteController::class, 'publicResolve'])->middleware('throttle:60,1,website-public-resolve');
Route::get('public/websites/tls-authorize', [WebsiteController::class, 'authorizeTls'])->middleware('throttle:300,1,website-tls-authorize');
Route::post('public/websites/{hostname}/availability/check', [PublicWebsiteAvailabilityController::class, 'check'])->middleware('throttle:20,1,website-public-availability');
Route::get('public/websites/{hostname}/availability/candidates', [PublicWebsiteAvailabilityController::class, 'candidates'])->middleware('throttle:12,1,website-public-availability-candidates');
Route::post('public/websites/{hostname}/coverage/check', [PublicWebsiteCoverageController::class, 'check'])->middleware('throttle:30,1,website-public-coverage');
Route::post('public/websites/{hostname}/quote-estimates', PublicQuoteEstimateController::class)->middleware('throttle:12,1,website-quote-estimate');
Route::post('public/websites/{hostname}/contact-enquiries', [PublicContactEnquiryController::class, 'store'])->middleware('throttle:5,1,website-contact-enquiry');
Route::post('public/websites/{hostname}/quote-requests', [QuoteRequestController::class, 'createFromWebsite'])->middleware('throttle:10,1,website-quote-request-create');
Route::get('public/websites/{hostname}/media/{media}', [WebsiteMediaController::class, 'publicImage'])->middleware('throttle:120,1,website-media-public');

Route::middleware(['auth:sanctum', 'account.active', 'verified'])
    ->prefix('organisations/{organisation}')
    ->middleware('tenant.organisation')
    ->group(function (): void {
        Route::get('website', [WebsiteController::class, 'show']);
        Route::patch('website', [WebsiteController::class, 'update'])->middleware('throttle:20,1,website-settings-update');
        Route::post('website/domains', [WebsiteController::class, 'addDomain'])->middleware('throttle:10,1,website-domain-create');
        Route::post('website/domains/{hostname}/verify', [WebsiteController::class, 'verifyDomain'])->middleware('throttle:10,1,website-domain-verify');
        Route::post('website/domains/{hostname}/primary', [WebsiteController::class, 'setPrimaryDomain'])->middleware('throttle:10,1,website-domain-primary');
        Route::delete('website/domains/{hostname}', [WebsiteController::class, 'deleteDomain'])->middleware('throttle:10,1,website-domain-delete');
        Route::get('website/media', [WebsiteMediaController::class, 'index']);
        Route::get('website/media/{media}/preview', [WebsiteMediaController::class, 'preview']);
        Route::post('website/media', [WebsiteMediaController::class, 'upload'])->middleware('throttle:20,1,website-media-upload');
        Route::post('website/media/{media}/approve', [WebsiteMediaController::class, 'approve'])->middleware('throttle:20,1,website-media-approve');
        Route::delete('website/media/{media}', [WebsiteMediaController::class, 'delete'])->middleware('throttle:30,1,website-media-delete');
    });
