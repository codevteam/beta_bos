<?php

namespace App\Contracts;

use App\Models\Tenant;

interface TenantRepository
{
    public function findActiveByHost(string $host): ?Tenant;

    public function findActive(int $id): ?Tenant;
}
