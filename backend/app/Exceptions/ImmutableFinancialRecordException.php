<?php

namespace App\Exceptions;

class ImmutableFinancialRecordException extends FinancialDomainException
{
    public function __construct(string $message = 'Posted financial records are immutable and cannot be modified or deleted.')
    {
        parent::__construct($message, 403, 'IMMUTABLE_FINANCIAL_RECORD');
    }
}
