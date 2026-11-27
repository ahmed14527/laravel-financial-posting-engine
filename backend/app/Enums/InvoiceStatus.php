<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';

    public function labelAr(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::Issued => 'مُصدرة',
        };
    }

    public function labelEn(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Issued => 'Issued',
        };
    }
}
