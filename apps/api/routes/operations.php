<?php

use App\Http\Controllers\Api\V1\Catalogues\EquipmentTypeController;
use App\Http\Controllers\Api\V1\Catalogues\TransportServiceController;
use App\Http\Controllers\Api\V1\Catalogues\VehicleTypeController;
use App\Http\Controllers\Api\V1\Compliance\ComplianceDocumentController;
use App\Http\Controllers\Api\V1\Depots\DepotController;
use App\Http\Controllers\Api\V1\Eligibility\EligibilityController;
use App\Http\Controllers\Api\V1\Fleet\VehicleController;
use App\Http\Controllers\Api\V1\Fleet\VehicleEquipmentController;
use App\Http\Controllers\Api\V1\Geography\ServiceAreaController;
use App\Http\Controllers\Api\V1\Organisations\OrganisationServiceController;
use App\Http\Controllers\Api\V1\Workforce\OrganisationProfileMediaController;
use App\Http\Controllers\Api\V1\Workforce\VehicleAuthorisationController;
use App\Http\Controllers\Api\V1\Workforce\WorkforceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'account.active', 'verified'])->group(function (): void {
    foreach (['services' => TransportServiceController::class, 'vehicle-types' => VehicleTypeController::class, 'equipment-types' => EquipmentTypeController::class] as $path => $controller) {
        Route::get("catalogues/{$path}", [$controller, 'index']);
        Route::prefix('platform')->middleware('platform.mfa')->group(function () use ($path, $controller): void {
            Route::get($path, [$controller, 'index']);
            Route::post($path, [$controller, 'store']);
            Route::patch("{$path}/{entry}", [$controller, 'update']);
        });
    }
    Route::prefix('platform')->middleware('platform.mfa')->group(function (): void {
        Route::get('compliance-document-types', [ComplianceDocumentController::class, 'platformTypes']);
        Route::post('compliance-document-types', [ComplianceDocumentController::class, 'storeType']);
        Route::patch('compliance-document-types/{entry}', [ComplianceDocumentController::class, 'updateType']);
        Route::get('compliance-documents/{document}/download', [ComplianceDocumentController::class, 'platformDownload'])->middleware('throttle:60,1,platform-compliance-download');
        Route::post('compliance-documents/{document}/review', [ComplianceDocumentController::class, 'platformReview'])->middleware('throttle:20,1,platform-compliance-review');
    });
    Route::prefix('organisations/{organisation}')->middleware('tenant.organisation')->group(function (): void {
        Route::get('services', [OrganisationServiceController::class, 'index']);
        Route::post('services', [OrganisationServiceController::class, 'store']);
        Route::get('services/{service}', [OrganisationServiceController::class, 'show']);
        Route::patch('services/{service}', [OrganisationServiceController::class, 'update']);
        Route::get('depots', [DepotController::class, 'index']);
        Route::post('depots', [DepotController::class, 'store']);
        Route::get('depots/{depot}', [DepotController::class, 'show']);
        Route::patch('depots/{depot}', [DepotController::class, 'update']);
        Route::post('depots/{depot}/primary', [DepotController::class, 'primary']);
        Route::post('depots/{depot}/deactivate', [DepotController::class, 'deactivate']);
        Route::get('service-areas', [ServiceAreaController::class, 'index']);
        Route::post('service-areas', [ServiceAreaController::class, 'store']);
        Route::post('service-areas/check-coverage', [ServiceAreaController::class, 'check'])->middleware('throttle:30,1,coverage-check');
        Route::get('service-areas/{area}', [ServiceAreaController::class, 'show']);
        Route::patch('service-areas/{area}', [ServiceAreaController::class, 'update']);
        Route::get('vehicles', [VehicleController::class, 'index']);
        Route::post('vehicles', [VehicleController::class, 'store']);
        Route::get('vehicles/{vehicle}', [VehicleController::class, 'show']);
        Route::patch('vehicles/{vehicle}', [VehicleController::class, 'update']);
        Route::post('vehicles/{vehicle}/activate', [VehicleController::class, 'activate']);
        Route::post('vehicles/{vehicle}/deactivate', [VehicleController::class, 'deactivate']);
        Route::post('vehicles/{vehicle}/retire', [VehicleController::class, 'retire']);
        Route::post('vehicles/{vehicle}/maintenance', [VehicleController::class, 'maintenance']);
        Route::post('vehicles/{resource}/images', [OrganisationProfileMediaController::class, 'upload'])->defaults('resourceType', 'vehicle')->middleware('throttle:10,1,vehicle-image-upload');
        Route::get('vehicles/{resource}/images', [OrganisationProfileMediaController::class, 'index'])->defaults('resourceType', 'vehicle');
        Route::get('vehicles/{resource}/images/{media}', [OrganisationProfileMediaController::class, 'show'])->defaults('resourceType', 'vehicle');
        Route::delete('vehicles/{resource}/images/{media}', [OrganisationProfileMediaController::class, 'destroy'])->defaults('resourceType', 'vehicle');
        Route::put('vehicles/{vehicle}/equipment', [VehicleEquipmentController::class, 'replace']);
        Route::get('workforce', [WorkforceController::class, 'index']);
        Route::post('workforce', [WorkforceController::class, 'store']);
        Route::get('workforce/{member}', [WorkforceController::class, 'show']);
        Route::patch('workforce/{member}', [WorkforceController::class, 'update']);
        Route::post('workforce/{resource}/images', [OrganisationProfileMediaController::class, 'upload'])->defaults('resourceType', 'workforce')->middleware('throttle:10,1,workforce-image-upload');
        Route::get('workforce/{resource}/images', [OrganisationProfileMediaController::class, 'index'])->defaults('resourceType', 'workforce');
        Route::get('workforce/{resource}/images/{media}', [OrganisationProfileMediaController::class, 'show'])->defaults('resourceType', 'workforce');
        Route::delete('workforce/{resource}/images/{media}', [OrganisationProfileMediaController::class, 'destroy'])->defaults('resourceType', 'workforce');
        Route::get('workforce/{member}/vehicles', [VehicleAuthorisationController::class, 'index']);
        Route::put('workforce/{member}/vehicles', [VehicleAuthorisationController::class, 'replace']);
        Route::get('compliance-document-types', [ComplianceDocumentController::class, 'types']);
        Route::get('compliance-requirements', [ComplianceDocumentController::class, 'requirements']);
        Route::put('compliance-requirements', [ComplianceDocumentController::class, 'saveRequirements']);
        Route::get('compliance-documents', [ComplianceDocumentController::class, 'index']);
        Route::post('compliance-documents', [ComplianceDocumentController::class, 'upload'])->middleware('throttle:10,1,compliance-upload');
        Route::get('compliance-documents/{document}', [ComplianceDocumentController::class, 'show']);
        Route::get('compliance-documents/{document}/download', [ComplianceDocumentController::class, 'download'])->middleware('throttle:60,1,compliance-download');
        Route::post('compliance-documents/{document}/review', [ComplianceDocumentController::class, 'review'])->middleware('throttle:20,1,compliance-review');
        Route::put('compliance-documents/{document}', [ComplianceDocumentController::class, 'replace'])->middleware('throttle:10,1,compliance-replacement');
        Route::post('operational-eligibility/check', [EligibilityController::class, 'check'])->middleware('throttle:20,1,eligibility-check');
        require __DIR__.'/availability.php';
    });
});
