<?php

namespace App\Policies;

use App\Enums\MembershipRole;
use App\Models\StoreSetting;
use App\Models\User;
use App\Tenancy\TenantContext;

class StoreSettingPolicy
{
    public function update(User $user, StoreSetting $setting): bool
    {
        $context = app(TenantContext::class);

        if (! $context->hasTenant() || $setting->tenant_id !== $context->id()) {
            return false;
        }

        return $user->memberships()
            ->where('tenant_id', $context->id())
            ->where('status', 'active')
            ->whereIn('role', [MembershipRole::TenantOwner, MembershipRole::StoreManager])
            ->exists();
    }
}
