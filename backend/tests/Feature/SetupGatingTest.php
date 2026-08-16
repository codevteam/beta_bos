<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetupGatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_register_returns_slug_and_api_key(): void
    {
        $host = 'register-setup.beta-bos.test';
        $registerPayload = [
            'slug' => 'setup-gating-store',
            'store_name' => 'Setup Gating Store',
            'manager_first_name' => 'Setup',
            'manager_last_name' => 'Gating',
            'email' => 'setup-gating@example.test',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ];

        $response = $this->withHeaders(['Host' => $host])
            ->post('http://'.$host.'/api/v1/store/register', $registerPayload);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'api_key',
                'tenant' => ['id', 'slug', 'name'],
                'user' => ['id', 'name', 'email', 'mobile'],
            ])
            ->assertJsonPath('tenant.slug', 'setup-gating-store');
    }

    public function test_store_register_api_key_is_usable_immediately(): void
    {
        $host = 'register-setup-immediate.beta-bos.test';
        $registerPayload = [
            'slug' => 'immediate-store',
            'store_name' => 'Immediate Store',
            'manager_first_name' => 'Immediate',
            'manager_last_name' => 'Test',
            'email' => 'immediate@example.test',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ];

        $response = $this->withHeaders(['Host' => $host])
            ->post('http://'.$host.'/api/v1/store/register', $registerPayload);

        $response->assertOk();
        $apiKey = $response->json('api_key');
        $tenantId = $response->json('tenant.id');
        $expectedDomain = 'store-'.$response->json('user.id').'.'.config('tenancy.base_domain', 'beta-bos.test');

        $this->withHeaders(['X-Store-Api-Key' => $apiKey])
            ->post('http://'.$expectedDomain.'/api/v1/store/auth/logout')
            ->assertNoContent();
    }
}
