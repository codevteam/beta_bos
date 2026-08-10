<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Draft = 'draft';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Returned = 'returned';

    public function transitionsTo(self ...$targets): bool
    {
        return in_array($this, $targets, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Cancelled, self::Returned], true);
    }

    public function isPaid(): bool
    {
        return in_array($this, [self::Paid, self::Shipped, self::Delivered, self::Returned], true);
    }
}
