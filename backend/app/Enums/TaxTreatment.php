<?php

namespace App\Enums;

enum TaxTreatment: string
{
    case Taxable = 'taxable';
    case ZeroRated = 'zero_rated';
    case Exempt = 'exempt';
    case OutOfScope = 'out_of_scope';

    public function isTaxable(): bool
    {
        return $this === self::Taxable;
    }

    public function labelAr(): string
    {
        return match ($this) {
            self::Taxable => 'خاضع للضريبة (15%)',
            self::ZeroRated => 'خاضع بنسبة الصفر (0%)',
            self::Exempt => 'معفى من الضريبة',
            self::OutOfScope => 'خارج نطاق الضريبة',
        };
    }

    public function labelEn(): string
    {
        return match ($this) {
            self::Taxable => 'Taxable',
            self::ZeroRated => 'Zero-Rated',
            self::Exempt => 'Exempt',
            self::OutOfScope => 'Out of Scope',
        };
    }
}
