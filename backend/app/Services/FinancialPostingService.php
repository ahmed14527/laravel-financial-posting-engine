<?php

namespace App\Services;

use App\Enums\AuditEventType;
use App\Enums\PostingBatchStatus;
use App\Enums\PostingSourceType;
use App\Exceptions\FinancialDomainException;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\PostingBatch;
use App\Models\PostingLine;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class FinancialPostingService
{
    public function __construct(
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly AuditTrailService $auditTrailService,
    ) {}

    /**
     * Post categorized operational Sub-Ledger movements for an invoice.
     *
     * Note: Account 1130 (Accounts Receivable) is intentionally NOT persisted here;
     * it is rendered in the read-only Accounting Interpretation view.
     *
     * @return array{batch: PostingBatch, created: bool}
     */
    public function postInvoice(Invoice $invoice, string $actor = 'system'): array
    {
        $invoice->loadMissing('lines');

        $groupedMovements = [];
        $vatByCostCenter = [];

        foreach ($invoice->lines as $line) {
            $groupKey = implode('|', [
                $line->account_code,
                $line->cost_center,
                $line->is_passthrough ? '1' : '0',
            ]);

            if (! isset($groupedMovements[$groupKey])) {
                $groupedMovements[$groupKey] = [
                    'account_code' => $line->account_code,
                    'amount_minor' => 0,
                    'cost_center' => $line->cost_center,
                    'is_passthrough' => $line->is_passthrough,
                    'description' => $line->description,
                ];
            } else {
                $groupedMovements[$groupKey]['description'] = "ترحيل فاتورة {$invoice->invoice_number}";
            }

            $groupedMovements[$groupKey]['amount_minor'] += $line->net_amount_minor;

            if ($line->vat_amount_minor > 0) {
                $vatByCostCenter[$line->cost_center] = ($vatByCostCenter[$line->cost_center] ?? 0) + $line->vat_amount_minor;
            }
        }

        $outputVatAccount = (string) config('financial.accounts.output_vat', '2170');

        foreach ($vatByCostCenter as $costCenter => $vatMinor) {
            if ($vatMinor <= 0) {
                continue;
            }

            $groupedMovements["{$outputVatAccount}|{$costCenter}|0"] = [
                'account_code' => $outputVatAccount,
                'amount_minor' => $vatMinor,
                'cost_center' => $costCenter,
                'is_passthrough' => false,
                'description' => "ضريبة القيمة المضافة المستحقة - {$invoice->invoice_number}",
            ];
        }

        return $this->postBatch(
            sourceType: PostingSourceType::Invoice,
            sourceId: $invoice->id,
            invoiceId: $invoice->id,
            movements: array_values($groupedMovements),
            actor: $actor,
        );
    }

    /**
     * Post exact reversal movements for a credit note by negating the original invoice's
     * persisted Sub-Ledger movements without modifying or deleting any historical records.
     *
     * @return array{batch: PostingBatch, created: bool}
     */
    public function postCreditNote(
        CreditNote $creditNote,
        PostingBatch $originalInvoiceBatch,
        string $actor = 'system',
    ): array {
        $originalInvoiceBatch->loadMissing('lines');

        if ($originalInvoiceBatch->lines->isEmpty()) {
            throw new FinancialDomainException('Original invoice posting batch has no movements to reverse.');
        }

        $reversalMovements = [];
        foreach ($originalInvoiceBatch->lines as $originalLine) {
            $reversalMovements[] = [
                'account_code' => $originalLine->account_code,
                'amount_minor' => -$originalLine->amount_minor,
                'cost_center' => $originalLine->cost_center,
                'is_passthrough' => $originalLine->is_passthrough,
                'description' => "عكس حركة بموجب إشعار دائن {$creditNote->credit_note_number}",
            ];
        }

        return $this->postBatch(
            sourceType: PostingSourceType::CreditNote,
            sourceId: $creditNote->id,
            invoiceId: $creditNote->invoice_id,
            movements: $reversalMovements,
            actor: $actor,
        );
    }

    /**
     * Three-layer duplicate-posting-safe batch creation:
     *  - Layer 1 (Business Logic): Guard against non-Sub-Ledger accounts (1130) & check active batch for source.
     *  - Layer 2 (DB Constraint): PostgreSQL partial unique index UNIQUE (source_type, source_id) WHERE deleted_at IS NULL.
     *  - Layer 3 (Savepoint Recovery): Nested transaction creates a PostgreSQL SAVEPOINT so a 23505 unique conflict
     *    rolls back cleanly to the savepoint without aborting the outer transaction, allowing safe retrieval of
     *    the existing active PostingBatch.
     *
     * @param  array<int, array{account_code: string, amount_minor: int, cost_center: string, is_passthrough: bool, description?: ?string}>  $movements
     * @return array{batch: PostingBatch, created: bool}
     */
    public function postBatch(
        PostingSourceType $sourceType,
        int $sourceId,
        int $invoiceId,
        array $movements,
        string $actor = 'system',
    ): array {
        if (count($movements) === 0) {
            throw new FinancialDomainException('Cannot create a financial posting batch with zero movements.');
        }

        $arAccount = (string) config('financial.accounts.accounts_receivable', '1130');
        foreach ($movements as $movement) {
            if ($movement['account_code'] === $arAccount) {
                throw new FinancialDomainException(
                    "Account [{$arAccount}] (Accounts Receivable) must not be persisted as an operational Sub-Ledger movement."
                );
            }

            if ((int) $movement['amount_minor'] === 0) {
                throw new FinancialDomainException('Zero-amount posting lines are not permitted.');
            }
        }

        // Layer 1: Check for an existing active posting batch for this exact source.
        $existingBatch = PostingBatch::query()
            ->where('source_type', $sourceType->value)
            ->where('source_id', $sourceId)
            ->with('lines.account')
            ->first();

        if ($existingBatch !== null) {
            $this->auditTrailService->record(
                eventType: AuditEventType::DuplicatePostingAttempt,
                entityType: $sourceType->value,
                entityId: $sourceId,
                metadata: [
                    'layer' => 'business_logic',
                    'existing_batch_id' => $existingBatch->id,
                    'existing_batch_number' => $existingBatch->batch_number,
                    'invoice_id' => $invoiceId,
                ],
                actor: $actor,
            );

            return [
                'batch' => $existingBatch,
                'created' => false,
            ];
        }

        // Layer 2 & 3: Insert batch inside a PostgreSQL SAVEPOINT (nested DB::transaction)
        // so that a race-condition 23505 unique violation does not leave the outer transaction in 25P02 aborted state.
        $batch = null;
        try {
            $batch = DB::transaction(function () use ($sourceType, $sourceId, $invoiceId): PostingBatch {
                return PostingBatch::query()->create([
                    'batch_number' => $this->numberGenerator->nextPostingBatchNumber(),
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'invoice_id' => $invoiceId,
                    'status' => PostingBatchStatus::Posted,
                    'posted_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException|QueryException $e) {
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }

            $recoveredBatch = PostingBatch::query()
                ->where('source_type', $sourceType->value)
                ->where('source_id', $sourceId)
                ->with('lines.account')
                ->first();

            if ($recoveredBatch === null) {
                throw $e;
            }

            $this->auditTrailService->record(
                eventType: AuditEventType::DuplicatePostingAttempt,
                entityType: $sourceType->value,
                entityId: $sourceId,
                metadata: [
                    'layer' => 'database_unique_constraint_savepoint_recovery',
                    'existing_batch_id' => $recoveredBatch->id,
                    'existing_batch_number' => $recoveredBatch->batch_number,
                    'invoice_id' => $invoiceId,
                ],
                actor: $actor,
            );

            return [
                'batch' => $recoveredBatch,
                'created' => false,
            ];
        }

        // Create all posting lines within the active outer transaction.
        // Any failure here rolls back the entire outer transaction (including the batch header).
        foreach ($movements as $movement) {
            PostingLine::query()->create([
                'posting_batch_id' => $batch->id,
                'invoice_id' => $invoiceId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'account_code' => $movement['account_code'],
                'amount_minor' => (int) $movement['amount_minor'],
                'cost_center' => $movement['cost_center'],
                'is_passthrough' => (bool) $movement['is_passthrough'],
                'description' => $movement['description'] ?? null,
            ]);
        }

        $batch->load('lines.account');

        $this->auditTrailService->record(
            eventType: AuditEventType::PostingBatchGenerated,
            entityType: 'posting_batch',
            entityId: $batch->id,
            metadata: [
                'batch_number' => $batch->batch_number,
                'source_type' => $sourceType->value,
                'source_id' => $sourceId,
                'invoice_id' => $invoiceId,
                'line_count' => $batch->lines->count(),
                'total_amount_minor' => $batch->totalAmountMinor(),
            ],
            actor: $actor,
        );

        return [
            'batch' => $batch,
            'created' => true,
        ];
    }

    /**
     * Explicit audited void operation for administrative recovery only (never exposed in normal UI).
     * Soft-deleting the batch releases the partial unique index while preserving the audit record.
     */
    public function voidBatchAudited(PostingBatch $batch, string $reason, string $actor = 'system'): void
    {
        DB::transaction(function () use ($batch, $reason, $actor): void {
            $lockedBatch = PostingBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $lockedBatch->markVoidedAudited($reason);

            $this->auditTrailService->record(
                eventType: AuditEventType::PostingVoided,
                entityType: 'posting_batch',
                entityId: $lockedBatch->id,
                metadata: [
                    'batch_number' => $lockedBatch->batch_number,
                    'source_type' => $lockedBatch->source_type->value,
                    'source_id' => $lockedBatch->source_id,
                    'reason' => $reason,
                ],
                actor: $actor,
            );
        });
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            || (string) $e->getCode() === '23505'
            || ($e->errorInfo[0] ?? null) === '23505'
            || (string) ($e->errorInfo[1] ?? '') === '1062';
    }
}
