<?php

namespace App\Services;

use App\Enums\TaxTreatment;
use App\Exceptions\FinancialCalculationException;
use App\Models\Account;
use App\Models\Invoice;
use App\Support\Money;

class InvoiceCalculationService
{
    /**
     * Calculate and validate a single invoice line using strict integer minor units (halalas)
     * and ROUND_HALF_UP VAT calculation.
     *
     * @param  array<string, mixed>  $lineInput
     * @return array{
     *     description: string,
     *     quantity: int,
     *     unit_price_minor: int,
     *     account_code: string,
     *     cost_center: string,
     *     is_passthrough: bool,
     *     tax_treatment: TaxTreatment,
     *     vat_rate_bps: int,
     *     net_amount_minor: int,
     *     vat_amount_minor: int,
     *     gross_amount_minor: int
     * }
     */
    public function calculateLine(array $lineInput, ?int $defaultVatRateBps = null): array
    {
        $defaultVatRateBps ??= (int) config('financial.default_vat_rate_bps', 1500);

        $description = trim((string) ($lineInput['description'] ?? ''));
        if ($description === '') {
            throw new FinancialCalculationException('Invoice line description is required.');
        }

        $quantity = (int) ($lineInput['quantity'] ?? 0);
        if ($quantity <= 0) {
            throw new FinancialCalculationException('Invoice line quantity must be greater than zero.');
        }

        if (isset($lineInput['unit_price_minor'])) {
            $unitPriceMinor = (int) $lineInput['unit_price_minor'];
        } elseif (isset($lineInput['unit_price'])) {
            $unitPriceMinor = Money::parseToMinor((string) $lineInput['unit_price']);
        } else {
            throw new FinancialCalculationException('Invoice line unit price is required.');
        }

        if ($unitPriceMinor <= 0) {
            throw new FinancialCalculationException('Invoice line unit price must be greater than zero.');
        }

        $accountCode = (string) ($lineInput['account_code'] ?? '');
        /** @var Account|null $account */
        $account = Account::query()->where('code', $accountCode)->where('is_active', true)->first();

        if ($account === null) {
            throw new FinancialCalculationException("Account code [{$accountCode}] does not exist or is inactive.");
        }

        if (! $account->is_selectable_for_invoice_line) {
            throw new FinancialCalculationException("Account code [{$accountCode}] cannot be directly assigned to an invoice line.");
        }

        // Explicit tax classification is mandatory — never assumed implicitly, even for pass-through items.
        $rawTaxTreatment = $lineInput['tax_treatment'] ?? null;
        if ($rawTaxTreatment instanceof TaxTreatment) {
            $taxTreatment = $rawTaxTreatment;
        } elseif (is_string($rawTaxTreatment) && $rawTaxTreatment !== '') {
            $taxTreatment = TaxTreatment::tryFrom($rawTaxTreatment)
                ?? throw new FinancialCalculationException("Unsupported tax treatment [{$rawTaxTreatment}].");
        } else {
            throw new FinancialCalculationException('Tax treatment must be explicitly specified for every invoice line.');
        }

        $ownerPayablesCode = (string) config('financial.accounts.owner_payables', '2190');
        $isPassthrough = array_key_exists('is_passthrough', $lineInput)
            ? (bool) $lineInput['is_passthrough']
            : $account->is_passthrough_default;

        if ($account->code === $ownerPayablesCode && ! $isPassthrough) {
            throw new FinancialCalculationException("Account [{$ownerPayablesCode}] represents owner payables and must be flagged as pass-through.");
        }

        if ($isPassthrough && $account->code !== $ownerPayablesCode) {
            throw new FinancialCalculationException("Pass-through lines must map to Owner Payables account [{$ownerPayablesCode}].");
        }

        $vatRateBps = $this->resolveVatRateBps($taxTreatment, $lineInput['vat_rate_bps'] ?? null, $defaultVatRateBps);

        $netAmountMinor = $quantity * $unitPriceMinor;
        $vatAmountMinor = $taxTreatment->isTaxable()
            ? Money::calculatePercentageRoundHalfUp($netAmountMinor, $vatRateBps)
            : 0;
        $grossAmountMinor = $netAmountMinor + $vatAmountMinor;

        $costCenter = trim((string) ($lineInput['cost_center'] ?? config('financial.default_cost_center', 'GENERAL')));
        if ($costCenter === '') {
            $costCenter = (string) config('financial.default_cost_center', 'GENERAL');
        }

        return [
            'description' => $description,
            'quantity' => $quantity,
            'unit_price_minor' => $unitPriceMinor,
            'account_code' => $account->code,
            'cost_center' => $costCenter,
            'is_passthrough' => $isPassthrough,
            'tax_treatment' => $taxTreatment,
            'vat_rate_bps' => $vatRateBps,
            'net_amount_minor' => $netAmountMinor,
            'vat_amount_minor' => $vatAmountMinor,
            'gross_amount_minor' => $grossAmountMinor,
        ];
    }

    /**
     * Calculate all lines and invoice totals on the backend.
     *
     * @param  array<int, array<string, mixed>>  $linesInput
     * @return array{
     *     lines: array<int, array<string, mixed>>,
     *     subtotal_minor: int,
     *     vat_total_minor: int,
     *     total_minor: int
     * }
     */
    public function calculateInvoice(array $linesInput, ?int $defaultVatRateBps = null): array
    {
        if (count($linesInput) === 0) {
            throw new FinancialCalculationException('An invoice must contain at least one line item.');
        }

        $calculatedLines = [];
        $subtotalMinor = 0;
        $vatTotalMinor = 0;

        foreach (array_values($linesInput) as $index => $lineInput) {
            $line = $this->calculateLine($lineInput, $defaultVatRateBps);
            $line['line_number'] = $index + 1;
            $calculatedLines[] = $line;

            $subtotalMinor += $line['net_amount_minor'];
            $vatTotalMinor += $line['vat_amount_minor'];
        }

        return [
            'lines' => $calculatedLines,
            'subtotal_minor' => $subtotalMinor,
            'vat_total_minor' => $vatTotalMinor,
            'total_minor' => $subtotalMinor + $vatTotalMinor,
        ];
    }

    /**
     * Recalculate and verify an existing persisted draft invoice before issuing it.
     *
     * @return array{
     *     subtotal_minor: int,
     *     vat_total_minor: int,
     *     total_minor: int,
     *     recalculated_lines: array<int, array<string, mixed>>
     * }
     */
    public function recalculateAndVerifyInvoice(Invoice $invoice): array
    {
        $invoice->loadMissing('lines');

        if ($invoice->lines->isEmpty()) {
            throw new FinancialCalculationException('Cannot issue an invoice with no line items.');
        }

        $subtotalMinor = 0;
        $vatTotalMinor = 0;
        $recalculatedLines = [];

        foreach ($invoice->lines as $line) {
            $calculated = $this->calculateLine([
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price_minor' => $line->unit_price_minor,
                'account_code' => $line->account_code,
                'cost_center' => $line->cost_center,
                'is_passthrough' => $line->is_passthrough,
                'tax_treatment' => $line->tax_treatment,
                'vat_rate_bps' => $line->tax_treatment->isTaxable() ? $line->vat_rate_bps : 0,
            ]);

            if (
                $line->net_amount_minor !== $calculated['net_amount_minor']
                || $line->vat_amount_minor !== $calculated['vat_amount_minor']
                || $line->gross_amount_minor !== $calculated['gross_amount_minor']
            ) {
                $line->update([
                    'net_amount_minor' => $calculated['net_amount_minor'],
                    'vat_amount_minor' => $calculated['vat_amount_minor'],
                    'gross_amount_minor' => $calculated['gross_amount_minor'],
                    'vat_rate_bps' => $calculated['vat_rate_bps'],
                ]);
            }

            $subtotalMinor += $calculated['net_amount_minor'];
            $vatTotalMinor += $calculated['vat_amount_minor'];
            $recalculatedLines[] = $calculated;
        }

        return [
            'subtotal_minor' => $subtotalMinor,
            'vat_total_minor' => $vatTotalMinor,
            'total_minor' => $subtotalMinor + $vatTotalMinor,
            'recalculated_lines' => $recalculatedLines,
        ];
    }

    private function resolveVatRateBps(TaxTreatment $taxTreatment, mixed $explicitVatRateBps, int $defaultVatRateBps): int
    {
        if (! $taxTreatment->isTaxable()) {
            if ($explicitVatRateBps !== null && (int) $explicitVatRateBps !== 0) {
                throw new FinancialCalculationException(
                    "Non-taxable treatment [{$taxTreatment->value}] must have a 0% VAT rate."
                );
            }

            return 0;
        }

        $rateBps = $explicitVatRateBps === null || $explicitVatRateBps === ''
            ? $defaultVatRateBps
            : (int) $explicitVatRateBps;

        if ($rateBps <= 0 || $rateBps > 10_000) {
            throw new FinancialCalculationException(
                "Taxable VAT rate in basis points must be between 1 and 10000; got [{$rateBps}]."
            );
        }

        return $rateBps;
    }
}
