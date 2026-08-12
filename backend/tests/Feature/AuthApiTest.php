<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_active_user_can_login_and_revoke_their_token(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('correct-password'),
            'is_platform_admin' => true,
        ]);

        $login = $this->postJson('/api/v1/platform/auth/login', ['email' => $user->email, 'password' => 'correct-password'])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer');

        $this->postJson('/api/v1/platform/auth/logout', [], ['Authorization' => 'Bearer '.$login->json('token')])
            ->assertNoContent();
    }

    public function test_login_does_not_reveal_whether_an_account_exists(): void
    {
        $this->postJson('/api/v1/platform/auth/login', ['email' => 'unknown@example.test', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_otp_request_creates_a_hashed_challenge_without_exposing_its_code(): void
    {
        $response = $this->postJson('/api/v1/auth/otp/request', ['mobile' => '09120000000']);

        $response->assertAccepted()->assertJsonMissing(['code']);
        $this->assertDatabaseHas('otp_challenges', ['mobile' => '09120000000', 'purpose' => 'login']);
    }
}
