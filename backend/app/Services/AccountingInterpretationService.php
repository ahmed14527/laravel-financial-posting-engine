<?php

namespace App\Services;

use App\Enums\PostingSourceType;
use App\Models\Account;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\PostingBatch;

/**
 * Generates a READ-ONLY illustrative Double-Entry (Debit / Credit) interpretation
 * derived from persisted Categorized Operational Sub-Ledger movements.
 *
 * IMPORTANT: Account 1130 (Accounts Receivable) is NOT persisted in posting_lines.
 * This service provides a presentation-layer accounting interpretation only.
 */
class AccountingInterpretationService
{
    /**
     * @return array{
     *     is_illustrative_only: bool,
     *     persisted_as_gl: bool,
     *     document_type: string,
     *     document_number: string,
     *     currency: string,
     *     derived_from_persisted_postings: bool,
     *     entries: array<int, array{account_code: string, account_name_ar: string, account_name_en: string, debit_minor: int, credit_minor: int, is_passthrough: bool, cost_center: string}>,
     *     total_debit_minor: int,
     *     total_credit_minor: int,
     *     is_balanced: bool
     * }
     */
    public function forInvoice(Invoice $invoice): array
    {
        $invoice->loadMissing(['lines.account']);

        $arAccount = $this->getAccount((string) config('financial.accounts.accounts_receivable', '1130'));
        $batch = PostingBatch::query()
            ->where('source_type', PostingSourceType::Invoice->value)
            ->where('source_id', $invoice->id)
            ->with('lines.account')
            ->first();

        $entries = [];
        $derivedFromPostings = $batch !== null && $batch->lines->isNotEmpty();

        if ($derivedFromPostings) {
            $receivableMinor = (int) $batch->lines->sum('amount_minor');
            $entries[] = [
                'account_code' => $arAccount->code,
                'account_name_ar' => $arAccount->name_ar,
                'account_name_en' => $arAccount->name_en,
                'debit_minor' => $receivableMinor,
                'credit_minor' => 0,
                'is_passthrough' => false,
                'cost_center' => (string) config('financial.default_cost_center', 'GENERAL'),
            ];

            foreach ($batch->lines as $line) {
                $entries[] = [
                    'account_code' => $line->account_code,
                    'account_name_ar' => $line->account?->name_ar ?? $line->account_code,
                    'account_name_en' => $line->account?->name_en ?? $line->account_code,
                    'debit_minor' => 0,
                    'credit_minor' => abs($line->amount_minor),
                    'is_passthrough' => $line->is_passthrough,
                    'cost_center' => $line->cost_center,
                ];
            }
        } else {
            // Preview for a draft invoice prior to issuance.
            $entries[] = [
                'account_code' => $arAccount->code,
                'account_name_ar' => $arAccount->name_ar,
                'account_name_en' => $arAccount->name_en,
                'debit_minor' => $invoice->total_minor,
                'credit_minor' => 0,
                'is_passthrough' => false,
                'cost_center' => (string) config('financial.default_cost_center', 'GENERAL'),
            ];

            foreach ($invoice->lines as $line) {
                $entries[] = [
                    'account_code' => $line->account_code,
                    'account_name_ar' => $line->account?->name_ar ?? $line->account_code,
                    'account_name_en' => $line->account?->name_en ?? $line->account_code,
                    'debit_minor' => 0,
                    'credit_minor' => $line->net_amount_minor,
                    'is_passthrough' => $line->is_passthrough,
                    'cost_center' => $line->cost_center,
                ];
            }

            if ($invoice->vat_total_minor > 0) {
                $vatAccount = $this->getAccount((string) config('financial.accounts.output_vat', '2170'));
                $entries[] = [
                    'account_code' => $vatAccount->code,
                    'account_name_ar' => $vatAccount->name_ar,
                    'account_name_en' => $vatAccount->name_en,
                    'debit_minor' => 0,
                    'credit_minor' => $invoice->vat_total_minor,
                    'is_passthrough' => false,
                    'cost_center' => (string) config('financial.default_cost_center', 'GENERAL'),
                ];
            }
        }

        return $this->finalizeInterpretation(
            documentType: 'invoice',
            documentNumber: $invoice->invoice_number,
            currency: $invoice->currency,
            derivedFromPostings: $derivedFromPostings,
            entries: $entries,
        );
    }

    /**
     * @return array{
     *     is_illustrative_only: bool,
     *     persisted_as_gl: bool,
     *     document_type: string,
     *     document_number: string,
     *     currency: string,
     *     derived_from_persisted_postings: bool,
     *     entries: array<int, array{account_code: string, account_name_ar: string, account_name_en: string, debit_minor: int, credit_minor: int, is_passthrough: bool, cost_center: string}>,
     *     total_debit_minor: int,
     *     total_credit_minor: int,
     *     is_balanced: bool
     * }
     */
    public function forCreditNote(CreditNote $creditNote): array
    {
        $creditNote->loadMissing(['invoice.lines.account']);

        $arAccount = $this->getAccount((string) config('financial.accounts.accounts_receivable', '1130'));
        $batch = PostingBatch::query()
            ->where('source_type', PostingSourceType::CreditNote->value)
            ->where('source_id', $creditNote->id)
            ->with('lines.account')
            ->first();

        $entries = [];
        $derivedFromPostings = $batch !== null && $batch->lines->isNotEmpty();

        if ($derivedFromPostings) {
            $receivableReductionMinor = 0;

            foreach ($batch->lines as $line) {
                $magnitude = abs($line->amount_minor);
                $receivableReductionMinor += $magnitude;

                $entries[] = [
                    'account_code' => $line->account_code,
                    'account_name_ar' => $line->account?->name_ar ?? $line->account_code,
                    'account_name_en' => $line->account?->name_en ?? $line->account_code,
                    'debit_minor' => $magnitude,
                    'credit_minor' => 0,
                    'is_passthrough' => $line->is_passthrough,
                    'cost_center' => $line->cost_center,
                ];
            }

            $entries[] = [
                'account_code' => $arAccount->code,
                'account_name_ar' => $arAccount->name_ar,
                'account_name_en' => $arAccount->name_en,
                'debit_minor' => 0,
                'credit_minor' => $receivableReductionMinor,
                'is_passthrough' => false,
                'cost_center' => (string) config('financial.default_cost_center', 'GENERAL'),
            ];
        } else {
            foreach ($creditNote->invoice->lines as $line) {
                $entries[] = [
                    'account_code' => $line->account_code,
                    'account_name_ar' => $line->account?->name_ar ?? $line->account_code,
                    'account_name_en' => $line->account?->name_en ?? $line->account_code,
                    'debit_minor' => $line->net_amount_minor,
                    'credit_minor' => 0,
                    'is_passthrough' => $line->is_passthrough,
                    'cost_center' => $line->cost_center,
                ];
            }

            if ($creditNote->vat_total_minor > 0) {
                $vatAccount = $this->getAccount((string) config('financial.accounts.output_vat', '2170'));
                $entries[] = [
                    'account_code' => $vatAccount->code,
                    'account_name_ar' => $vatAccount->name_ar,
                    'account_name_en' => $vatAccount->name_en,
                    'debit_minor' => $creditNote->vat_total_minor,
                    'credit_minor' => 0,
                    'is_passthrough' => false,
                    'cost_center' => (string) config('financial.default_cost_center', 'GENERAL'),
                ];
            }

            $entries[] = [
                'account_code' => $arAccount->code,
                'account_name_ar' => $arAccount->name_ar,
                'account_name_en' => $arAccount->name_en,
                'debit_minor' => 0,
                'credit_minor' => $creditNote->total_minor,
                'is_passthrough' => false,
                'cost_center' => (string) config('financial.default_cost_center', 'GENERAL'),
            ];
        }

        return $this->finalizeInterpretation(
            documentType: 'credit_note',
            documentNumber: $creditNote->credit_note_number,
            currency: $creditNote->currency,
            derivedFromPostings: $derivedFromPostings,
            entries: $entries,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     * @return array<string, mixed>
     */
    private function finalizeInterpretation(
        string $documentType,
        string $documentNumber,
        string $currency,
        bool $derivedFromPostings,
        array $entries,
    ): array {
        $totalDebit = array_sum(array_column($entries, 'debit_minor'));
        $totalCredit = array_sum(array_column($entries, 'credit_minor'));

        return [
            'is_illustrative_only' => true,
            'persisted_as_gl' => false,
            'document_type' => $documentType,
            'document_number' => $documentNumber,
            'currency' => $currency,
            'derived_from_persisted_postings' => $derivedFromPostings,
            'entries' => $entries,
            'total_debit_minor' => $totalDebit,
            'total_credit_minor' => $totalCredit,
            'is_balanced' => $totalDebit === $totalCredit,
        ];
    }

    private function getAccount(string $code): Account
    {
        return Account::query()->where('code', $code)->first() ?? new Account([
            'code' => $code,
            'name_ar' => $code,
            'name_en' => $code,
        ]);
    }
}
