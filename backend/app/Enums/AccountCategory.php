<?php

namespace App\Enums;

enum AccountCategory: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Revenue = 'revenue';

    public function labelAr(): string
    {
        return match ($this) {
            self::Asset => 'أصل',
            self::Liability => 'التزام',
            self::Revenue => 'إيراد',
        };
    }

    public function labelEn(): string
    {
        return match ($this) {
            self::Asset => 'Asset',
            self::Liability => 'Liability',
            self::Revenue => 'Revenue',
        };
    }
}
