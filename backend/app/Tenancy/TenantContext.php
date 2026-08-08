<?php

namespace App\Tenancy;

use App\Models\Tenant;
use LogicException;

class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function id(): int
    {
        if ($this->tenant === null) {
            throw new LogicException('Tenant context has not been resolved.');
        }

        return $this->tenant->getKey();
    }

    public function tenant(): Tenant
    {
        if ($this->tenant === null) {
            throw new LogicException('Tenant context has not been resolved.');
        }

        return $this->tenant;
    }
}
