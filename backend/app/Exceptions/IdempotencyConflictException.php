<?php

namespace App\Exceptions;

class IdempotencyConflictException extends FinancialDomainException
{
    public function __construct(string $message = 'Idempotency key has already been used with a different request payload.')
    {
        parent::__construct($message, 409, 'IDEMPOTENCY_CONFLICT');
    }
}
