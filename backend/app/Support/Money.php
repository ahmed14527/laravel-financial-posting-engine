<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    private const int SCALE = 100;

    private const int BPS_DENOMINATOR = 10_000;

    /**
     * Parse a decimal amount string (e.g. "1000.00", "250.5", "1000") into integer minor units (halalas)
     * without using floating-point arithmetic.
     */
    public static function parseToMinor(string|int $amount): int
    {
        if (is_int($amount)) {
            return $amount * self::SCALE;
        }

        $normalized = str_replace([',', ' '], '', trim($amount));

        if (! preg_match('/^(-)?(\d+)(?:\.(\d+))?$/', $normalized, $matches)) {
            throw new InvalidArgumentException("Invalid monetary amount: [{$amount}]");
        }

        $isNegative = ($matches[1] ?? '') === '-';
        $whole = $matches[2];
        $fraction = $matches[3] ?? '';

        if (strlen($fraction) > 2) {
            throw new InvalidArgumentException("Monetary amount [{$amount}] cannot have more than 2 decimal places.");
        }

        $paddedFraction = str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        $minor = ((int) $whole * self::SCALE) + (int) $paddedFraction;

        return $isNegative ? -$minor : $minor;
    }

    /**
     * Calculate VAT in minor units from a net amount in minor units and a VAT rate in basis points
     * (e.g. 1500 = 15.00%) using strict ROUND_HALF_UP integer arithmetic (zero floats).
     */
    public static function calculatePercentageRoundHalfUp(int $amountMinor, int $rateBps): int
    {
        if ($rateBps < 0) {
            throw new InvalidArgumentException('Rate in basis points cannot be negative.');
        }

        if ($amountMinor === 0 || $rateBps === 0) {
            return 0;
        }

        $sign = $amountMinor < 0 ? -1 : 1;
        $absAmount = abs($amountMinor);

        // Use bcmath to guarantee no 64-bit integer overflow on very large values.
        $numerator = bcmul((string) $absAmount, (string) $rateBps, 0);
        $quotient = bcdiv($numerator, (string) self::BPS_DENOMINATOR, 0);
        $remainder = bcmod($numerator, (string) self::BPS_DENOMINATOR);

        // ROUND_HALF_UP: if remainder * 2 >= denominator, round away from zero.
        $doubledRemainder = bcmul($remainder, '2', 0);
        if (bccomp($doubledRemainder, (string) self::BPS_DENOMINATOR, 0) >= 0) {
            $quotient = bcadd($quotient, '1', 0);
        }

        return $sign * (int) $quotient;
    }

    public static function formatMinor(int $amountMinor, string $currency = 'SAR', bool $showSign = false): string
    {
        $isNegative = $amountMinor < 0;
        $absMinor = abs($amountMinor);
        $major = intdiv($absMinor, self::SCALE);
        $minor = $absMinor % self::SCALE;

        $formattedNumber = number_format($major).'.'.str_pad((string) $minor, 2, '0', STR_PAD_LEFT);

        $prefix = '';
        if ($isNegative) {
            $prefix = '-';
        } elseif ($showSign && $amountMinor > 0) {
            $prefix = '+';
        }

        return trim("{$prefix}{$currency} {$formattedNumber}");
    }

    public static function formatDecimal(int $amountMinor): string
    {
        $isNegative = $amountMinor < 0;
        $absMinor = abs($amountMinor);
        $major = intdiv($absMinor, self::SCALE);
        $minor = $absMinor % self::SCALE;

        return ($isNegative ? '-' : '').$major.'.'.str_pad((string) $minor, 2, '0', STR_PAD_LEFT);
    }

    public static function formatBpsAsPercent(int $rateBps): string
    {
        $whole = intdiv($rateBps, 100);
        $fraction = $rateBps % 100;

        if ($fraction === 0) {
            return "{$whole}%";
        }

        return $whole.'.'.rtrim(str_pad((string) $fraction, 2, '0', STR_PAD_LEFT), '0').'%';
    }
}
