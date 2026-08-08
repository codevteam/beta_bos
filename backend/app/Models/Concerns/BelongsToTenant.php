<?php

namespace App\Models\Concerns;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $context = app(TenantContext::class);

            if (! $context->hasTenant()) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where($builder->getModel()->getTable().'.tenant_id', $context->id());
        });

        static::creating(function (self $model): void {
            $context = app(TenantContext::class);

            // If the tenant_id was explicitly set (e.g. by a factory assigning
            // it directly), trust it. Otherwise derive it from the resolved
            // request context, which is the only source of truth in real API
            // requests — never the request body, query or route params.
            if ($model->tenant_id !== null) {
                if ($context->hasTenant() && (int) $model->tenant_id !== $context->id()) {
                    throw new LogicException('Tenant-owned records cannot be created for another tenant.');
                }

                return;
            }

            if (! $context->hasTenant()) {
                throw new LogicException('Tenant-owned records require a tenant context.');
            }

            $model->tenant_id = $context->id();
        });
    }
}
