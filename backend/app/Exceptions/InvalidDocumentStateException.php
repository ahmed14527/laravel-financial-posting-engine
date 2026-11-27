<?php

namespace App\Exceptions;

class InvalidDocumentStateException extends FinancialDomainException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 422, 'INVALID_DOCUMENT_STATE');
    }
}
