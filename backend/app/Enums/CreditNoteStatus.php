<?php

namespace App\Enums;

enum CreditNoteStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';

    public function labelAr(): string
    {
        return match ($this) {
            self::Draft => 'مسودة',
            self::Issued => 'مُصدر',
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
