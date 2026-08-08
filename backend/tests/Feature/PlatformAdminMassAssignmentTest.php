<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminMassAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_payload_cannot_create_platform_admin_via_mass_assignment(): void
    {
        $user = User::create([
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'secret123',
            'status' => 'active',
            'is_platform_admin' => true,
        ]);

        $this->assertFalse((bool) $user->is_platform_admin);
    }

    public function test_user_payload_cannot_update_platform_admin_via_mass_assignment(): void
    {
        $user = User::create([
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'secret123',
            'status' => 'active',
        ]);

        $user->fill(['is_platform_admin' => true]);
        $user->save();

        $this->assertFalse((bool) $user->fresh()->is_platform_admin);
    }
}
