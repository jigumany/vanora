<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\Audit\RecordAuditEvent;
use App\Domains\Intelligence\Actions\ConfirmInventorySuggestions;
use App\Domains\Intelligence\Actions\ResolveQuoteRequestAccess;
use App\Http\Requests\Api\V1\Intelligence\UpdateInventorySuggestionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProviderInventoryReviewController
{
    public function updateSuggestion(UpdateInventorySuggestionRequest $request, InventoryAnalysisController $controller, ResolveQuoteRequestAccess $access,
        OperationalPermissions $permissions, RecordAuditEvent $audit): JsonResponse
    {
        return $controller->updateSuggestion($request, $access, $permissions, $audit);
    }

    public function confirm(Request $request, InventoryAnalysisController $controller, ResolveQuoteRequestAccess $access,
        OperationalPermissions $permissions, ConfirmInventorySuggestions $confirm): JsonResponse
    {
        return $controller->confirm($request, $access, $permissions, $confirm);
    }
}
