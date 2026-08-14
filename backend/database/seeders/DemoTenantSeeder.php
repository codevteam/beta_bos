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

        Domain::query()->firstOrCreate(
            ['host' => 'demo.'.$baseDomain],
            [
                'tenant_id' => $tenant->id,
                'type' => 'subdomain',
                'is_primary' => true,
                'status' => 'active',
                'verified_at' => now(),
                'verification_token' => null,
            ]
        );

        Store::query()->firstOrCreate(
            ['tenant_id' => $tenant->id],
            ['name' => 'Demo Store', 'legal_name' => 'Demo Store', 'status' => 'active']
        );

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

        TenantMembership::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $user->id],
            ['role' => MembershipRole::TenantOwner->value, 'status' => 'active']
        );
    }
}
