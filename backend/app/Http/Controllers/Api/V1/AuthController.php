<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::query()->where('email', mb_strtolower($data['email']))->first();

        if ($user === null || $user->status !== UserStatus::Active || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        return $this->tokenResponse($user);
    }

    public function requestOtp(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate(['mobile' => ['required', 'string', 'max:20']]);
        $otp->request($data['mobile']);

        return response()->json(['message' => 'If eligible, a verification code has been sent.'], 202);
    }

    public function verifyOtp(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate(['mobile' => ['required', 'string', 'max:20'], 'code' => ['required', 'digits:6']]);
        $user = $otp->verifyLogin($data['mobile'], $data['code']);

        if ($user === null) {
            throw ValidationException::withMessages(['code' => ['Invalid or expired verification code.']]);
        }

        return $this->tokenResponse($user);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(status: 204);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $token = Str::random(60);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => mb_strtolower($request->email)],
            ['token' => $token, 'created_at' => now()]
        );

        return response()->json(['message' => 'Password reset link sent if the email exists.'], 202);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $passwordRules = ['required', 'string', 'min:'.config('password.min_length'), 'confirmed'];

        if (config('password.require_uppercase')) {
            $passwordRules[] = 'regex:/[A-Z]/';
        }
        if (config('password.require_lowercase')) {
            $passwordRules[] = 'regex:/[a-z]/';
        }
        if (config('password.require_numbers')) {
            $passwordRules[] = 'regex:/[0-9]/';
        }
        if (config('password.require_special_characters')) {
            $passwordRules[] = 'regex:/[^A-Za-z0-9]/';
        }

        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => $passwordRules,
        ]);

        $record = DB::table('password_reset_tokens')->where('email', mb_strtolower($data['email']))->first();

        if (! $record || ! hash_equals((string) $record->token, $data['token'])) {
            throw ValidationException::withMessages(['email' => ['Invalid or expired reset token.']]);
        }

        $user = User::where('email', mb_strtolower($data['email']))->firstOrFail();
        $user->update(['password' => Hash::make($data['password'])]);

        DB::table('password_reset_tokens')->where('email', mb_strtolower($data['email']))->delete();

        return response()->json(status: 204);
    }

    private function tokenResponse(User $user): JsonResponse
    {
        return response()->json([
            'token' => $user->createToken('api')->plainTextToken,
            'token_type' => 'Bearer',
            'user' => $user->only(['id', 'name', 'email', 'mobile']),
        ]);
    }
}
