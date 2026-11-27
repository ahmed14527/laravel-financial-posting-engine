<?php

namespace Tests\Feature;

use App\Enums\AuditEventType;
use App\Enums\TaxTreatment;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\PostingBatch;
use App\Models\PostingLine;
use App\Services\AuditTrailService;
use App\Services\InvoiceCreationService;
use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdempotencyAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccountSeeder::class);

        $this->customer = Customer::query()->create([
            'code' => 'CUST-9003',
            'name' => 'شركة اختبار عدم التكرار',
            'email' => 'sensitive@customer.test',
            'phone' => '+966555555555',
            'vat_number' => '310999888777003',
        ]);
    }

    public function test_repeated_idempotency_key_returns_original_result_without_duplicate_postings(): void
    {
        $invoice = app(InvoiceCreationService::class)->create([
            'customer_id' => $this->customer->id,
            'lines' => [
                [
                    'description' => 'Backend Services',
                    'quantity' => 1,
                    'unit_price_minor' => 100_000,
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'tax_treatment' => TaxTreatment::Taxable->value,
                ],
            ],
        ]);

        $key = 'idem-issue-invoice-001';

        $first = $this->withHeader('Idempotency-Key', $key)
            ->postJson("/api/v1/invoices/{$invoice->id}/issue", ['issue_note' => 'first-call']);

        $first->assertOk()
            ->assertHeader('X-Idempotent-Replayed', 'false')
            ->assertJsonPath('data.invoice.status', 'issued')
            ->assertJsonPath('data.already_issued', false);

        $second = $this->withHeader('Idempotency-Key', $key)
            ->postJson("/api/v1/invoices/{$invoice->id}/issue", ['issue_note' => 'first-call']);

        $second->assertOk()
            ->assertHeader('X-Idempotent-Replayed', 'true')
            ->assertJsonPath('data.posting_batch.id', $first->json('data.posting_batch.id'))
            ->assertJsonPath('data.invoice.invoice_number', $first->json('data.invoice.invoice_number'));

        $this->assertSame(1, PostingBatch::query()->count());
        $this->assertSame(2, PostingLine::query()->count());
    }

    public function test_reusing_idempotency_key_with_different_payload_returns_409(): void
    {
        $creator = app(InvoiceCreationService::class);

        $invoiceA = $creator->create([
            'customer_id' => $this->customer->id,
            'lines' => [
                [
                    'description' => 'Service A',
                    'quantity' => 1,
                    'unit_price_minor' => 100_000,
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'tax_treatment' => TaxTreatment::Taxable->value,
                ],
            ],
        ]);

        $invoiceB = $creator->create([
            'customer_id' => $this->customer->id,
            'lines' => [
                [
                    'description' => 'Service B',
                    'quantity' => 1,
                    'unit_price_minor' => 200_000,
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'tax_treatment' => TaxTreatment::Taxable->value,
                ],
            ],
        ]);

        $sharedKey = 'idem-reused-conflict-key';

        $this->withHeader('Idempotency-Key', $sharedKey)
            ->postJson("/api/v1/invoices/{$invoiceA->id}/issue")
            ->assertOk();

        // Reuse exact same key against a different invoice (different payload fingerprint)
        $conflict = $this->withHeader('Idempotency-Key', $sharedKey)
            ->postJson("/api/v1/invoices/{$invoiceB->id}/issue");

        $conflict->assertStatus(409)
            ->assertJsonPath('error', 'IDEMPOTENCY_CONFLICT');

        // Invoice B must still be draft and unposted
        $this->assertSame('draft', $invoiceB->fresh()->status->value);
        $this->assertSame(1, PostingBatch::query()->count());

        $this->assertDatabaseHas('audit_logs', [
            'event_type' => AuditEventType::IdempotencyConflict->value,
        ]);
    }

    public function test_audit_trail_strips_sensitive_customer_data(): void
    {
        $log = app(AuditTrailService::class)->record(
            eventType: AuditEventType::InvoiceCreated,
            entityType: 'invoice',
            entityId: 999,
            metadata: [
                'invoice_number' => 'INV-2026-99999',
                'email' => 'sensitive@customer.test',
                'phone' => '+966555555555',
                'vat_number' => '310999888777003',
                'nested' => [
                    'address' => 'Riyadh Secret St',
                    'amount_minor' => 100_000,
                ],
            ],
        );

        $fresh = AuditLog::query()->findOrFail($log->id);

        $this->assertArrayHasKey('invoice_number', $fresh->metadata);
        $this->assertArrayNotHasKey('email', $fresh->metadata);
        $this->assertArrayNotHasKey('phone', $fresh->metadata);
        $this->assertArrayNotHasKey('vat_number', $fresh->metadata);
        $this->assertArrayNotHasKey('address', $fresh->metadata['nested']);
        $this->assertSame(100_000, $fresh->metadata['nested']['amount_minor']);
    }
}
