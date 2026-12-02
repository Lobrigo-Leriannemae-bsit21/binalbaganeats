<?php

namespace App\Enums;

enum BuyForMePayment: string
{
    case Gcash = 'gcash';
    case Cod = 'cod';

    public function label(): string
    {
        return match ($this) {
            self::Gcash => 'GCash',
            self::Cod => 'Cash on Delivery',
        };
    }
}