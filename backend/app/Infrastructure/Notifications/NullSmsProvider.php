<?php

namespace App\Infrastructure\Notifications;

use App\Contracts\SmsProvider;

class NullSmsProvider implements SmsProvider
{
    public function sendOtp(string $mobile, string $code): void
    {
        // A real provider is configured only after business validation; never log OTP values.
    }
}
