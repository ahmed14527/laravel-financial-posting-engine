<?php

namespace App\Enums;

enum InvoiceCreditStatus: string
{
    case None = 'none';
    case Credited = 'credited';

    public function labelAr(): string
    {
        return match ($this) {
            self::None => 'غير مُشعرة دائناً',
            self::Credited => 'مُشعرة دائناً بالكامل',
        };
    }

    public function labelEn(): string
    {
        return match ($this) {
            self::None => 'Not Credited',
            self::Credited => 'Fully Credited',
        };
    }
}
