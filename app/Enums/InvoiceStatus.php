<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case Expired = 'expired';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Unpaid => 'Belum lunas',
            self::Paid => 'Lunas',
            self::Expired => 'Kedaluwarsa',
            self::Void => 'Batal',
        };
    }
}
