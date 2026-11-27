<?php

namespace App\Exceptions;

use DomainException;

class FinancialDomainException extends DomainException
{
    public function __construct(
        string $message,
        protected int $httpStatus = 422,
        protected string $errorCode = 'FINANCIAL_DOMAIN_ERROR',
    ) {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
