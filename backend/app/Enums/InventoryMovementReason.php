<?php

namespace App\Enums;

enum InventoryMovementReason: string
{
    case Receipt = 'receipt';
    case Reservation = 'reservation';
    case Release = 'release';
    case Sale = 'sale';
    case Return = 'return';
    case Adjustment = 'adjustment';
}
