<?php

namespace App\Exceptions;

class FinancialCalculationException extends FinancialDomainException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 422, 'FINANCIAL_CALCULATION_ERROR');
    }
}
