<?php

namespace App\Services;

use App\Models\DocumentSequence;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class DocumentNumberGenerator
{
    public function nextInvoiceNumber(): string
    {
        $year = now()->format('Y');

        return sprintf('INV-%s-%05d', $year, $this->nextValue("INV-{$year}"));
    }

    public function nextCreditNoteNumber(): string
    {
        $year = now()->format('Y');

        return sprintf('CN-%s-%05d', $year, $this->nextValue("CN-{$year}"));
    }

    public function nextPostingBatchNumber(): string
    {
        $year = now()->format('Y');

        return sprintf('PB-%s-%05d', $year, $this->nextValue("PB-{$year}"));
    }

    public function nextCustomerCode(): string
    {
        return sprintf('CUST-%04d', $this->nextValue('CUST'));
    }

    /**
     * Atomically allocate the next sequential integer using a row-level lock
     * and PostgreSQL savepoint handling for first-time sequence creation.
     */
    private function nextValue(string $sequenceKey): int
    {
        return DB::transaction(function () use ($sequenceKey): int {
            $sequence = DocumentSequence::query()
                ->where('sequence_key', $sequenceKey)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                try {
                    DB::transaction(function () use ($sequenceKey): void {
                        DocumentSequence::query()->create([
                            'sequence_key' => $sequenceKey,
                            'last_number' => 0,
                        ]);
                    });
                } catch (UniqueConstraintViolationException|QueryException $e) {
                    if (! $this->isUniqueViolation($e)) {
                        throw $e;
                    }
                }

                $sequence = DocumentSequence::query()
                    ->where('sequence_key', $sequenceKey)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $nextNumber = $sequence->last_number + 1;
            $sequence->update(['last_number' => $nextNumber]);

            return $nextNumber;
        }, attempts: 3);
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            || (string) $e->getCode() === '23505'
            || ($e->errorInfo[0] ?? null) === '23505'
            || (string) ($e->errorInfo[1] ?? '') === '1062';
    }
}
