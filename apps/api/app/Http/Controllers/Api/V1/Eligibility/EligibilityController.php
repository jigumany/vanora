<?php

namespace App\Http\Controllers\Api\V1\Eligibility;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Domains\Eligibility\CheckOperationalEligibility;
use App\Http\Controllers\Controller;
use App\Http\Requests\Eligibility\EligibilityRequest;

class EligibilityController extends Controller
{
    public function check(EligibilityRequest $request, OperationalPermissions $permissions, CheckOperationalEligibility $eligibility)
    {
        $context = $request->attributes->get(TenantContext::class);
        abort_unless($permissions->organisation($context->user, $context, 'organisation.eligibility.view'), 403);

        return response()->json($eligibility->handle($context, $request->validated()));
    }
}
