<?php

namespace App\Services;

class ShippingService
{
    public function calculate(int $totalAmount): int
    {
        return (int) config('payment.flat_rate_shipping', 20000);
    }

    public function getMethod(): string
    {
        return 'flat_rate';
    }
}
