<?php

return [

    'driver' => env('PAYMENT_DRIVER', 'fake'),

    'flat_rate_shipping' => (int) env('SHIPPING_FLAT_RATE', 20000),

];
