<?php

namespace App\Enums;

enum PostingSourceType: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';

    public function labelAr(): string
    {
        return match ($this) {
            self::Invoice => 'فاتورة عميل',
            self::CreditNote => 'إشعار دائن',
        };
    }

    public function labelEn(): string
    {
        return match ($this) {
            self::Invoice => 'Invoice',
            self::CreditNote => 'Credit Note',
        };
    }
}
