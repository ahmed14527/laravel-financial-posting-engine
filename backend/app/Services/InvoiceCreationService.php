<?php

namespace App\Services;

use App\Enums\AuditEventType;
use App\Enums\InvoiceCreditStatus;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

class InvoiceCreationService
{
    public function __construct(
        private readonly InvoiceCalculationService $calculationService,
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly AuditTrailService $auditTrailService,
    ) {}

    /**
     * Create a draft invoice with backend-calculated lines and totals.
     *
     * @param  array{
     *     customer_id: int,
     *     issue_date?: ?string,
     *     due_date?: ?string,
     *     notes?: ?string,
     *     currency?: string,
     *     lines: array<int, array<string, mixed>>
     * }  $data
     */
    public function create(array $data, string $actor = 'system'): Invoice
    {
        $calculated = $this->calculationService->calculateInvoice($data['lines']);

        return DB::transaction(function () use ($data, $calculated, $actor): Invoice {
            $invoice = Invoice::query()->create([
                'invoice_number' => $this->numberGenerator->nextInvoiceNumber(),
                'customer_id' => (int) $data['customer_id'],
                'currency' => strtoupper((string) ($data['currency'] ?? config('financial.currency', 'SAR'))),
                'status' => InvoiceStatus::Draft,
                'credit_status' => InvoiceCreditStatus::None,
                'issue_date' => $data['issue_date'] ?? now()->toDateString(),
                'due_date' => $data['due_date'] ?? now()->addDays(15)->toDateString(),
                'subtotal_minor' => $calculated['subtotal_minor'],
                'vat_total_minor' => $calculated['vat_total_minor'],
                'total_minor' => $calculated['total_minor'],
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($calculated['lines'] as $line) {
                $invoice->lines()->create($line);
            }

            $this->auditTrailService->record(
                eventType: AuditEventType::InvoiceCreated,
                entityType: 'invoice',
                entityId: $invoice->id,
                metadata: [
                    'invoice_number' => $invoice->invoice_number,
                    'customer_id' => $invoice->customer_id,
                    'currency' => $invoice->currency,
                    'line_count' => count($calculated['lines']),
                    'subtotal_minor' => $invoice->subtotal_minor,
                    'vat_total_minor' => $invoice->vat_total_minor,
                    'total_minor' => $invoice->total_minor,
                ],
                actor: $actor,
            );

            return $invoice->load(['customer', 'lines.account']);
        });
    }
}
