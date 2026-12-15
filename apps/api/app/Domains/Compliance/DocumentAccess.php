<?php

namespace App\Domains\Compliance;

use App\Domains\AccessControl\OperationalPermissions;
use App\Domains\AccessControl\TenantContext;
use App\Models\User;

final class DocumentAccess
{
    public function __construct(private readonly OperationalPermissions $permissions) {}

    public function canView(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.compliance.view');
    }

    public function canUpload(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.compliance.upload');
    }

    public function canReview(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.compliance.review');
    }

    public function canDownload(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.compliance.download');
    }

    public function canManageRequirements(User $user, TenantContext $context): bool
    {
        return $this->permissions->organisation($user, $context, 'organisation.compliance.requirements.manage');
    }
}
