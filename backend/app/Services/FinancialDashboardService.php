<?php

namespace App\Services;

use App\Enums\AccountCategory;
use App\Enums\CreditNoteStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PostingBatchStatus;
use App\Models\Account;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\PostingLine;
use Illuminate\Support\Collection;

class FinancialDashboardService
{
    /**
     * Compute real-time financial KPIs from persisted Sub-Ledger movements and documents.
     * Owner pass-through lines (is_passthrough = true / 2190) are strictly excluded from Net Revenue.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $issuedInvoicesQuery = Invoice::query()->where('status', InvoiceStatus::Issued->value);
        $issuedCreditNotesQuery = CreditNote::query()->where('status', CreditNoteStatus::Issued->value);

        $issuedInvoicesCount = (clone $issuedInvoicesQuery)->count();
        $issuedInvoicesTotalMinor = (int) (clone $issuedInvoicesQuery)->sum('total_minor');
        $draftInvoicesCount = Invoice::query()->where('status', InvoiceStatus::Draft->value)->count();

        $issuedCreditNotesCount = (clone $issuedCreditNotesQuery)->count();
        $issuedCreditNotesTotalMinor = (int) (clone $issuedCreditNotesQuery)->sum('total_minor');

        $netRevenueMinor = (int) PostingLine::query()
            ->join('posting_batches', 'posting_batches.id', '=', 'posting_lines.posting_batch_id')
            ->join('accounts', 'accounts.code', '=', 'posting_lines.account_code')
            ->whereNull('posting_batches.deleted_at')
            ->where('posting_batches.status', PostingBatchStatus::Posted->value)
            ->where('accounts.category', AccountCategory::Revenue->value)
            ->where('posting_lines.is_passthrough', false)
            ->sum('posting_lines.amount_minor');

        $outputVatAccount = (string) config('financial.accounts.output_vat', '2170');
        $outputVatMinor = (int) PostingLine::query()
            ->join('posting_batches', 'posting_batches.id', '=', 'posting_lines.posting_batch_id')
            ->whereNull('posting_batches.deleted_at')
            ->where('posting_batches.status', PostingBatchStatus::Posted->value)
            ->where('posting_lines.account_code', $outputVatAccount)
            ->sum('posting_lines.amount_minor');

        $ownerPayablesMinor = (int) PostingLine::query()
            ->join('posting_batches', 'posting_batches.id', '=', 'posting_lines.posting_batch_id')
            ->whereNull('posting_batches.deleted_at')
            ->where('posting_batches.status', PostingBatchStatus::Posted->value)
            ->where('posting_lines.is_passthrough', true)
            ->sum('posting_lines.amount_minor');

        $accountSummaries = $this->accountBalances();

        $recentMovements = PostingLine::query()
            ->whereHas('batch', fn ($q) => $q->where('status', PostingBatchStatus::Posted->value))
            ->with(['account', 'batch', 'invoice.customer'])
            ->latest('id')
            ->limit(15)
            ->get();

        return [
            'currency' => (string) config('financial.currency', 'SAR'),
            'issued_invoices_count' => $issuedInvoicesCount,
            'issued_invoices_total_minor' => $issuedInvoicesTotalMinor,
            'draft_invoices_count' => $draftInvoicesCount,
            'issued_credit_notes_count' => $issuedCreditNotesCount,
            'issued_credit_notes_total_minor' => $issuedCreditNotesTotalMinor,
            'net_revenue_minor' => $netRevenueMinor,
            'output_vat_minor' => $outputVatMinor,
            'owner_payables_minor' => $ownerPayablesMinor,
            'account_summaries' => $accountSummaries,
            'recent_movements' => $recentMovements,
        ];
    }

    /**
     * Summarize active Sub-Ledger balances grouped by Chart of Accounts code.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function accountBalances(): Collection
    {
        $totalsByAccount = PostingLine::query()
            ->selectRaw('posting_lines.account_code, SUM(posting_lines.amount_minor) as net_minor, COUNT(posting_lines.id) as movement_count')
            ->join('posting_batches', 'posting_batches.id', '=', 'posting_lines.posting_batch_id')
            ->whereNull('posting_batches.deleted_at')
            ->where('posting_batches.status', PostingBatchStatus::Posted->value)
            ->groupBy('posting_lines.account_code')
            ->get()
            ->keyBy('account_code');

        return Account::query()
            ->orderBy('code')
            ->get()
            ->map(function (Account $account) use ($totalsByAccount): array {
                $row = $totalsByAccount->get($account->code);

                return [
                    'account' => $account,
                    'net_minor' => (int) ($row->net_minor ?? 0),
                    'movement_count' => (int) ($row->movement_count ?? 0),
                ];
            });
    }
}
