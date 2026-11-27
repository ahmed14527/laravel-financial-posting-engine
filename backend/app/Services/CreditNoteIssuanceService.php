<?php

namespace App\Services;

use App\Enums\AuditEventType;
use App\Enums\CreditNoteStatus;
use App\Enums\InvoiceCreditStatus;
use App\Enums\PostingSourceType;
use App\Exceptions\DuplicateCreditNoteException;
use App\Exceptions\FinancialDomainException;
use App\Exceptions\InvalidDocumentStateException;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\PostingBatch;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class CreditNoteIssuanceService
{
    public function __construct(
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly FinancialPostingService $postingService,
        private readonly AuditTrailService $auditTrailService,
    ) {}

    /**
     * Create a draft full credit note linked to an existing issued invoice.
     */
    public function createDraft(int $invoiceId, string $reason, string $actor = 'system'): CreditNote
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidDocumentStateException('Credit note reason is required.');
        }

        try {
            return DB::transaction(function () use ($invoiceId, $cleanReason, $actor): CreditNote {
                /** @var Invoice $invoice */
                $invoice = Invoice::query()
                    ->whereKey($invoiceId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertInvoiceEligibleForCreditNote($invoice);

                $creditNote = CreditNote::query()->create([
                    'credit_note_number' => $this->numberGenerator->nextCreditNoteNumber(),
                    'invoice_id' => $invoice->id,
                    'customer_id' => $invoice->customer_id,
                    'currency' => $invoice->currency,
                    'status' => CreditNoteStatus::Draft,
                    'reason' => $cleanReason,
                    'issue_date' => now()->toDateString(),
                    'subtotal_minor' => $invoice->subtotal_minor,
                    'vat_total_minor' => $invoice->vat_total_minor,
                    'total_minor' => $invoice->total_minor,
                ]);

                $this->auditTrailService->record(
                    eventType: AuditEventType::CreditNoteCreated,
                    entityType: 'credit_note',
                    entityId: $creditNote->id,
                    metadata: [
                        'credit_note_number' => $creditNote->credit_note_number,
                        'invoice_id' => $invoice->id,
                        'invoice_number' => $invoice->invoice_number,
                        'total_minor' => $creditNote->total_minor,
                    ],
                    actor: $actor,
                );

                return $creditNote->load(['invoice.lines.account', 'customer']);
            });
        } catch (FinancialDomainException $e) {
            $this->auditTrailService->record(
                eventType: AuditEventType::PostingRejected,
                entityType: 'invoice',
                entityId: $invoiceId,
                metadata: [
                    'operation' => 'credit_note.create',
                    'error_code' => $e->errorCode(),
                    'reason' => $e->getMessage(),
                ],
                actor: $actor,
            );

            throw $e;
        }
    }

    /**
     * Issue an existing draft credit note, generating negative reversal movements in the Sub-Ledger
     * without modifying or deleting the original invoice or its financial movements.
     *
     * @return array{credit_note: CreditNote, invoice: Invoice, batch: PostingBatch, already_issued: bool}
     */
    public function issue(int $creditNoteId, string $actor = 'system'): array
    {
        try {
            return DB::transaction(function () use ($creditNoteId, $actor): array {
                $creditNoteRef = CreditNote::query()->findOrFail($creditNoteId);

                // Deterministic lock ordering: lock parent Invoice first, then CreditNote.
                /** @var Invoice $invoice */
                $invoice = Invoice::query()
                    ->whereKey($creditNoteRef->invoice_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                /** @var CreditNote $creditNote */
                $creditNote = CreditNote::query()
                    ->whereKey($creditNoteId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($creditNote->isIssued()) {
                    $existingBatch = PostingBatch::query()
                        ->where('source_type', PostingSourceType::CreditNote->value)
                        ->where('source_id', $creditNote->id)
                        ->with('lines.account')
                        ->firstOrFail();

                    $this->auditTrailService->record(
                        eventType: AuditEventType::DuplicatePostingAttempt,
                        entityType: 'credit_note',
                        entityId: $creditNote->id,
                        metadata: [
                            'credit_note_number' => $creditNote->credit_note_number,
                            'existing_batch_id' => $existingBatch->id,
                            'existing_batch_number' => $existingBatch->batch_number,
                            'reason' => 'credit_note_already_issued',
                        ],
                        actor: $actor,
                    );

                    return [
                        'credit_note' => $creditNote->load(['invoice', 'customer']),
                        'invoice' => $invoice,
                        'batch' => $existingBatch,
                        'already_issued' => true,
                    ];
                }

                $this->assertInvoiceEligibleForCreditNote($invoice, $creditNote->id);

                $originalBatch = PostingBatch::query()
                    ->where('source_type', PostingSourceType::Invoice->value)
                    ->where('source_id', $invoice->id)
                    ->with('lines')
                    ->first();

                if ($originalBatch === null) {
                    throw new InvalidDocumentStateException(
                        "Original invoice [{$invoice->invoice_number}] has no active posting batch to reverse."
                    );
                }

                // Enforce PostgreSQL partial unique index (invoice_id WHERE status = 'issued') inside a savepoint.
                try {
                    DB::transaction(function () use ($creditNote, $invoice): void {
                        $creditNote->subtotal_minor = $invoice->subtotal_minor;
                        $creditNote->vat_total_minor = $invoice->vat_total_minor;
                        $creditNote->total_minor = $invoice->total_minor;
                        $creditNote->status = CreditNoteStatus::Issued;
                        $creditNote->issue_date = $creditNote->issue_date ?? now()->toDateString();
                        $creditNote->issued_at = now();
                        $creditNote->save();
                    });
                } catch (UniqueConstraintViolationException|QueryException $e) {
                    if ($this->isUniqueViolation($e)) {
                        throw new DuplicateCreditNoteException(
                            "Invoice [{$invoice->invoice_number}] already has an issued full credit note."
                        );
                    }

                    throw $e;
                }

                // Generate reversal posting batch with negative Sub-Ledger lines.
                $postingResult = $this->postingService->postCreditNote($creditNote, $originalBatch, $actor);

                // Update invoice credit status ONLY — original invoice lines, totals, and posting records remain untouched.
                $invoice->credit_status = InvoiceCreditStatus::Credited;
                $invoice->save();

                $this->auditTrailService->record(
                    eventType: AuditEventType::CreditNoteIssued,
                    entityType: 'credit_note',
                    entityId: $creditNote->id,
                    metadata: [
                        'credit_note_number' => $creditNote->credit_note_number,
                        'invoice_id' => $invoice->id,
                        'invoice_number' => $invoice->invoice_number,
                        'posting_batch_id' => $postingResult['batch']->id,
                        'posting_batch_number' => $postingResult['batch']->batch_number,
                        'subtotal_minor' => $creditNote->subtotal_minor,
                        'vat_total_minor' => $creditNote->vat_total_minor,
                        'total_minor' => $creditNote->total_minor,
                    ],
                    actor: $actor,
                );

                return [
                    'credit_note' => $creditNote->fresh(['invoice.lines.account', 'customer']),
                    'invoice' => $invoice->fresh(['customer', 'lines.account']),
                    'batch' => $postingResult['batch'],
                    'already_issued' => ! $postingResult['created'],
                ];
            });
        } catch (FinancialDomainException $e) {
            $this->auditTrailService->record(
                eventType: AuditEventType::PostingRejected,
                entityType: 'credit_note',
                entityId: $creditNoteId,
                metadata: [
                    'operation' => 'credit_note.issue',
                    'error_code' => $e->errorCode(),
                    'reason' => $e->getMessage(),
                ],
                actor: $actor,
            );

            throw $e;
        }
    }

    /**
     * Convenience atomic workflow: create and immediately issue a full credit note.
     *
     * @return array{credit_note: CreditNote, invoice: Invoice, batch: PostingBatch, already_issued: bool}
     */
    public function createAndIssue(int $invoiceId, string $reason, string $actor = 'system'): array
    {
        return DB::transaction(function () use ($invoiceId, $reason, $actor): array {
            $creditNote = $this->createDraft($invoiceId, $reason, $actor);

            return $this->issue($creditNote->id, $actor);
        });
    }

    private function assertInvoiceEligibleForCreditNote(Invoice $invoice, ?int $ignoreCreditNoteId = null): void
    {
        if (! $invoice->isIssued()) {
            throw new InvalidDocumentStateException(
                "Cannot create or issue a credit note for invoice [{$invoice->invoice_number}] because it is not issued (current status: {$invoice->status->value})."
            );
        }

        $alreadyHasIssuedCreditNote = CreditNote::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', CreditNoteStatus::Issued->value)
            ->when($ignoreCreditNoteId !== null, fn ($q) => $q->where('id', '!=', $ignoreCreditNoteId))
            ->exists();

        if ($invoice->isCredited() || $alreadyHasIssuedCreditNote) {
            throw new DuplicateCreditNoteException(
                "Invoice [{$invoice->invoice_number}] has already been fully credited and cannot receive another full credit note."
            );
        }
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            || (string) $e->getCode() === '23505'
            || ($e->errorInfo[0] ?? null) === '23505'
            || (string) ($e->errorInfo[1] ?? '') === '1062';
    }
}
