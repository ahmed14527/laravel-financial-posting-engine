<?php

namespace App\Enums;

enum PostingBatchStatus: string
{
    case Posted = 'posted';
    case Voided = 'voided';

    public function labelAr(): string
    {
        return match ($this) {
            self::Posted => 'مُرحّل',
            self::Voided => 'مُلغى (مسترد بالتدقيق)',
        };
    }
}
