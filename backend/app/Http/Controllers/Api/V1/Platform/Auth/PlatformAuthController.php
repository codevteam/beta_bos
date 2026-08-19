<?php

namespace App\Http\Controllers\Api\V1\Platform\Auth;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PlatformAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        $user = User::query()->where('email', mb_strtolower($data['email']))->first();

        if ($user === null || $user->status !== UserStatus::Active || ! $user->is_platform_admin || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        return $this->tokenResponse($user);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(status: 204);
    }

    private function tokenResponse(User $user): JsonResponse
    {
        $expiration = config('security.platform_token_expiration');

        $token = $user->createToken('platform-admin');

        if ($expiration !== null) {
            $token->accessToken->expires_at = now()->addMinutes((int) $expiration);
            $token->accessToken->save();
        }

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => $expiration !== null ? (int) $expiration * 60 : null,
            'user' => $user->only(['id', 'name', 'email', 'mobile']),
        ]);
    }
}
