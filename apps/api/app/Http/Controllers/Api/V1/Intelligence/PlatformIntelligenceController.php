<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\Intelligence\Services\MatchCatalogueItem;
use App\Models\InventoryItem;
use App\Models\InventoryItemAlias;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlatformIntelligenceController
{
    public function summary(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $permissions->platform($user, 'platform.intelligence.view'), 403);
        $period = now()->subDays(30);
        $analyses = DB::table('inventory_analysis_requests')->where('created_at', '>=', $period);

        return response()->json(['data' => [
            'period_days' => 30,
            'analyses' => (clone $analyses)->count(),
            'completed' => (clone $analyses)->whereIn('status', ['completed', 'requires_review'])->count(),
            'failed' => (clone $analyses)->where('status', 'failed')->count(),
            'requires_review' => (clone $analyses)->where('status', 'requires_review')->count(),
            'estimated_usage' => DB::table('inventory_analysis_usage')->where('recorded_at', '>=', $period)->selectRaw('COALESCE(SUM(image_count),0) AS images, COALESCE(SUM(input_tokens),0) AS input_tokens, COALESCE(SUM(output_tokens),0) AS output_tokens, COALESCE(SUM(estimated_cost_microusd),0) AS cost_microusd')->first(),
            'recent_failure_categories' => DB::table('inventory_analysis_requests')->where('status', 'failed')->where('created_at', '>=', $period)
                ->select('error_classification')->selectRaw('COUNT(*) AS occurrences')->groupBy('error_classification')->orderByDesc('occurrences')->limit(10)->get(),
        ]])->header('Cache-Control', 'no-store, private');
    }

    public function failures(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $permissions->platform($user, 'platform.intelligence.view'), 403);
        $data = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $failures = DB::table('inventory_analysis_requests as analysis')
            ->join('organisations as organisation', 'organisation.id', '=', 'analysis.provider_organisation_id')
            ->where('analysis.status', 'failed')->orderByDesc('analysis.created_at')
            ->select(['analysis.public_id as id', 'organisation.public_id as organisation_id', 'organisation.name as organisation_name',
                'analysis.error_classification', 'analysis.attempt_count', 'analysis.created_at', 'analysis.completed_at'])
            ->paginate($data['per_page'] ?? 30);

        return response()->json($failures)->header('Cache-Control', 'no-store, private');
    }

    public function organisations(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $permissions->platform($user, 'platform.intelligence.view'), 403);
        $data = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $query = DB::table('inventory_analysis_requests as analysis')->join('organisations as organisation', 'organisation.id', '=', 'analysis.provider_organisation_id')
            ->leftJoin('inventory_analysis_usage as usage', 'usage.analysis_request_id', '=', 'analysis.id')
            ->where('analysis.created_at', '>=', now()->subDays(30))
            ->select('organisation.public_id', 'organisation.name')
            ->selectRaw('COUNT(*) AS analysis_count')
            ->selectRaw("COUNT(*) FILTER (WHERE analysis.status = 'failed') AS failed_count")
            ->selectRaw("COUNT(*) FILTER (WHERE analysis.status = 'requires_review') AS review_count")
            ->selectRaw('COALESCE(SUM(usage.image_count), 0) AS image_count')
            ->selectRaw('COALESCE(SUM(usage.input_tokens), 0) AS input_tokens')
            ->selectRaw('COALESCE(SUM(usage.output_tokens), 0) AS output_tokens')
            ->selectRaw('COALESCE(SUM(usage.estimated_cost_microusd), 0) AS estimated_cost_microusd')
            ->groupBy('organisation.public_id', 'organisation.name')->orderByDesc('analysis_count');

        return response()->json($query->paginate($data['per_page'] ?? 30))->header('Cache-Control', 'no-store, private');
    }

    public function aliases(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $permissions->platform($user, 'platform.intelligence.view'), 403);

        return response()->json(['data' => InventoryItemAlias::query()->with('inventoryItem:id,public_id,name,code')
            ->orderBy('normalized_alias')->paginate(100)])->header('Cache-Control', 'no-store, private');
    }

    public function createAlias(Request $request, OperationalPermissions $permissions): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $permissions->platform($user, 'platform.intelligence.aliases.manage'), 403);
        $data = $request->validate(['inventory_item_id' => ['required', 'string', 'size:26'], 'alias' => ['required', 'string', 'min:1', 'max:180']]);
        $item = InventoryItem::query()->where('public_id', $data['inventory_item_id'])->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))->firstOrFail();
        $normalized = MatchCatalogueItem::normalize($data['alias']);
        if ($normalized === '') {
            throw ValidationException::withMessages(['alias' => 'Enter a useful catalogue alias.']);
        }
        try {
            $alias = InventoryItemAlias::query()->create(['inventory_item_id' => $item->getKey(), 'alias' => trim($data['alias']),
                'normalized_alias' => $normalized, 'created_by_user_id' => $user->getKey()]);
        } catch (QueryException) {
            throw ValidationException::withMessages(['alias' => 'That alias is already configured.']);
        }

        return response()->json(['data' => ['id' => $alias->getKey(), 'alias' => $alias->alias,
            'normalized_alias' => $alias->normalized_alias, 'catalogue_item_id' => $item->public_id, 'catalogue_item_name' => $item->name]], 201);
    }

    public function deleteAlias(Request $request, int $alias, OperationalPermissions $permissions): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $permissions->platform($user, 'platform.intelligence.aliases.manage'), 403);
        InventoryItemAlias::query()->whereKey($alias)->delete();

        return response()->json([], 204);
    }
}
