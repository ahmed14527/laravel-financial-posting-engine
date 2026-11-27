<?php

namespace App\Exceptions;

class DuplicateCreditNoteException extends FinancialDomainException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 422, 'DUPLICATE_CREDIT_NOTE');
    }
}
