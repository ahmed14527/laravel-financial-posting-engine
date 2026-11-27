<?php

namespace App\Services;

use App\Enums\AuditEventType;
use App\Enums\InvoiceStatus;
use App\Enums\PostingSourceType;
use App\Exceptions\FinancialDomainException;
use App\Exceptions\InvalidDocumentStateException;
use App\Models\Invoice;
use App\Models\PostingBatch;
use Illuminate\Support\Facades\DB;
use Throwable;

class InvoiceIssuanceService
{
    public function __construct(
        private readonly InvoiceCalculationService $calculationService,
        private readonly FinancialPostingService $postingService,
        private readonly AuditTrailService $auditTrailService,
    ) {}

    /**
     * Issue a draft invoice atomically:
     *  1. Acquire row-level lock (SELECT ... FOR UPDATE) on the invoice.
     *  2. If already issued, safely return existing posting batch without duplicating movements.
     *  3. Recalculate & verify all lines and VAT calculations on the backend.
     *  4. Generate the categorized Sub-Ledger posting batch & lines.
     *  5. Transition invoice status to Issued and commit.
     *
     * @return array{invoice: Invoice, batch: PostingBatch, already_issued: bool}
     */
    public function issue(int $invoiceId, string $actor = 'system'): array
    {
        try {
            return DB::transaction(function () use ($invoiceId, $actor): array {
                /** @var Invoice $invoice */
                $invoice = Invoice::query()
                    ->whereKey($invoiceId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $invoice->load(['customer', 'lines.account']);

                if ($invoice->isIssued()) {
                    $existingBatch = PostingBatch::query()
                        ->where('source_type', PostingSourceType::Invoice->value)
                        ->where('source_id', $invoice->id)
                        ->with('lines.account')
                        ->first();

                    if ($existingBatch === null) {
                        throw new InvalidDocumentStateException(
                            "Invoice [{$invoice->invoice_number}] is marked as issued but has no active posting batch."
                        );
                    }

                    $this->auditTrailService->record(
                        eventType: AuditEventType::DuplicatePostingAttempt,
                        entityType: 'invoice',
                        entityId: $invoice->id,
                        metadata: [
                            'invoice_number' => $invoice->invoice_number,
                            'existing_batch_id' => $existingBatch->id,
                            'existing_batch_number' => $existingBatch->batch_number,
                            'reason' => 'invoice_already_issued',
                        ],
                        actor: $actor,
                    );

                    return [
                        'invoice' => $invoice,
                        'batch' => $existingBatch,
                        'already_issued' => true,
                    ];
                }

                if (! $invoice->isDraft()) {
                    throw new InvalidDocumentStateException(
                        "Invoice [{$invoice->invoice_number}] cannot be issued from status [{$invoice->status->value}]."
                    );
                }

                // Step 2 & 3: Backend recalculation and tax validation.
                $recalculated = $this->calculationService->recalculateAndVerifyInvoice($invoice);
                $invoice->refresh();
                $invoice->load(['customer', 'lines.account']);

                $invoice->subtotal_minor = $recalculated['subtotal_minor'];
                $invoice->vat_total_minor = $recalculated['vat_total_minor'];
                $invoice->total_minor = $recalculated['total_minor'];

                // Step 6 & 7: Generate categorized financial posting batch and lines.
                $postingResult = $this->postingService->postInvoice($invoice, $actor);

                // Step 8: Update invoice status and timestamps.
                $invoice->status = InvoiceStatus::Issued;
                $invoice->issue_date = $invoice->issue_date ?? now()->toDateString();
                $invoice->issued_at = now();
                $invoice->save();

                $this->auditTrailService->record(
                    eventType: AuditEventType::InvoiceIssued,
                    entityType: 'invoice',
                    entityId: $invoice->id,
                    metadata: [
                        'invoice_number' => $invoice->invoice_number,
                        'posting_batch_id' => $postingResult['batch']->id,
                        'posting_batch_number' => $postingResult['batch']->batch_number,
                        'subtotal_minor' => $invoice->subtotal_minor,
                        'vat_total_minor' => $invoice->vat_total_minor,
                        'total_minor' => $invoice->total_minor,
                        'currency' => $invoice->currency,
                    ],
                    actor: $actor,
                );

                return [
                    'invoice' => $invoice->fresh(['customer', 'lines.account']),
                    'batch' => $postingResult['batch'],
                    'already_issued' => ! $postingResult['created'],
                ];
            }, attempts: 3);
        } catch (FinancialDomainException $e) {
            $this->auditTrailService->record(
                eventType: AuditEventType::PostingRejected,
                entityType: 'invoice',
                entityId: $invoiceId,
                metadata: [
                    'error_code' => $e->errorCode(),
                    'reason' => $e->getMessage(),
                ],
                actor: $actor,
            );

            throw $e;
        } catch (Throwable $e) {
            throw $e;
        }
    }
}
