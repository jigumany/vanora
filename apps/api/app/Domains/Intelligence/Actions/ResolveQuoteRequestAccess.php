<?php

namespace App\Domains\Intelligence\Actions;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Models\QuoteRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ResolveQuoteRequestAccess
{
    public function handle(Request $request, OperationalPermissions $permissions, bool $manage = false): QuoteRequest
    {
        $guest = $request->attributes->get(QuoteRequest::class);
        if ($guest instanceof QuoteRequest) {
            abort_unless((string) $request->route('request') === $guest->public_id && $request->bearerToken() !== null, 404);

            return $guest;
        }

        $context = $request->attributes->get(TenantContext::class);
        if ($context instanceof TenantContext) {
            $publicId = $request->route('quote');
            abort_unless(is_string($publicId), 404);
            $quote = QuoteRequest::query()->where('provider_organisation_id', $context->organisation->getKey())
                ->where('public_id', $publicId)->firstOrFail();
            Gate::authorize('view', [$quote, $context]);
            if ($manage) {
                abort_unless($permissions->organisation($context->user, $context, 'organisation.intelligence.manage'), 403);
            }

            return $quote;
        }

        $user = $request->user();
        $publicId = $request->route('request');
        abort_unless($user !== null && is_string($publicId), 404);

        return QuoteRequest::query()->where('customer_user_id', $user->getKey())->where('public_id', $publicId)->firstOrFail();
    }
}
