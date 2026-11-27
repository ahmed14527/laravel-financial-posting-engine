<?php

namespace App\Exceptions;

class DuplicatePostingException extends FinancialDomainException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 409, 'DUPLICATE_POSTING');
    }
}
