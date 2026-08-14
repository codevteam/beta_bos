<?php

namespace Database\Seeders;

use App\Enums\MembershipRole;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(
            ['slug' => 'demo'],
            ['name' => 'Demo Store', 'status' => 'active']
        );

        $baseDomain = rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');
        $host = 'demo.'.$baseDomain;

        $domain = Domain::withoutGlobalScopes()->where('host', $host)->first();

        if ($domain === null) {
            $domain = Domain::query()->create([
                'tenant_id' => $tenant->id,
                'host' => $host,
                'type' => 'subdomain',
                'is_primary' => true,
                'status' => 'active',
                'verified_at' => now(),
                'verification_token' => null,
            ]);
        }

        $store = Store::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first();

        if ($store === null) {
            Store::query()->create([
                'tenant_id' => $tenant->id,
                'name' => 'Demo Store',
                'legal_name' => 'Demo Store',
                'status' => 'active',
            ]);
        }

        $email = 'demo@'.$baseDomain;

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Demo Owner',
                'first_name' => 'Demo',
                'last_name' => 'Owner',
                'password' => Hash::make('password'),
                'status' => 'active',
            ]
        );

        $membership = TenantMembership::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();

        if ($membership === null) {
            TenantMembership::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'role' => MembershipRole::TenantOwner->value,
                'status' => 'active',
            ]);
        }
    }
}
