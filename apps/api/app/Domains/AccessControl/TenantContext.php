<?php

namespace App\Domains\AccessControl;

use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;

final readonly class TenantContext
{
    public function __construct(
        public Organisation $organisation,
        public User $user,
        public OrganisationMembership $membership,
        public string $executionScope = 'organisation',
    ) {}
}
