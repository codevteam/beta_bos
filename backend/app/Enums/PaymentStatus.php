<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function isFinal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed, self::Refunded], true);
    }
}
