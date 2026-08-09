<?php

namespace App\Infrastructure\Persistence;

use App\Contracts\TenantRepository;
use App\Models\Domain;
use App\Models\Tenant;

class EloquentTenantRepository implements TenantRepository
{
    public function findActiveByHost(string $host): ?Tenant
    {
        return Domain::withoutGlobalScopes()
            ->where('host', $host)
            ->where('status', 'active')
            ->with('tenant')
            ->first()
            ?->tenant;
    }

    public function findActive(int $id): ?Tenant
    {
        return Tenant::withoutGlobalScopes()
            ->where('id', $id)
            ->where('status', 'active')
            ->first();
    }
}
