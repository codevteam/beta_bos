<?php

namespace App\Services;

use App\Contracts\SmsProvider;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public function __construct(private readonly SmsProvider $sms) {}

    public function request(string $mobile, string $purpose = 'login'): void
    {
        $latest = OtpChallenge::query()->where('mobile', $mobile)->where('purpose', $purpose)->latest()->first();

        if ($latest?->created_at?->isAfter(now()->subMinute())) {
            throw ValidationException::withMessages(['mobile' => ['Please wait before requesting another code.']]);
        }

        $code = (string) random_int(100000, 999999);
        OtpChallenge::query()->create([
            'user_id' => User::query()->where('mobile', $mobile)->value('id'),
            'mobile' => $mobile,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(5),
        ]);
        $this->sms->sendOtp($mobile, $code);
    }

    public function verifyLogin(string $mobile, string $code): ?User
    {
        $challenge = OtpChallenge::query()->where('mobile', $mobile)->where('purpose', 'login')
            ->whereNull('consumed_at')->where('expires_at', '>', now())->latest()->first();

        if ($challenge === null || $challenge->attempts >= 5 || ! Hash::check($code, $challenge->code_hash)) {
            if ($challenge !== null) {
                $challenge->increment('attempts');
            }

            return null;
        }

        $challenge->update(['consumed_at' => now()]);

        return User::query()->where('mobile', $mobile)->where('status', 'active')->first();
    }
}
