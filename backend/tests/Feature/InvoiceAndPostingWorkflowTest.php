<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\PostingSourceType;
use App\Enums\TaxTreatment;
use App\Models\Customer;
use App\Models\PostingBatch;
use App\Models\PostingLine;
use App\Services\AccountingInterpretationService;
use App\Services\FinancialDashboardService;
use App\Services\InvoiceCreationService;
use App\Services\InvoiceIssuanceService;
use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceAndPostingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccountSeeder::class);

        $this->customer = Customer::query()->create([
            'code' => 'CUST-9001',
            'name' => 'شركة اختبار الفوترة',
            'vat_number' => '310000000000003',
        ]);
    }

    public function test_creating_a_valid_invoice_calculates_totals_on_backend(): void
    {
        $response = $this->postJson('/api/v1/invoices', [
            'customer_id' => $this->customer->id,
            'lines' => [
                [
                    'description' => 'Backend Services',
                    'quantity' => 1,
                    'unit_price' => '1000.00',
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'tax_treatment' => TaxTreatment::Taxable->value,
                ],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', InvoiceStatus::Draft->value)
            ->assertJsonPath('data.subtotal_minor', 100_000)
            ->assertJsonPath('data.vat_total_minor', 15_000)
            ->assertJsonPath('data.total_minor', 115_000);

        $this->assertDatabaseCount('posting_batches', 0);
        $this->assertDatabaseCount('posting_lines', 0);
    }

    public function test_issuing_invoice_creates_correct_sub_ledger_movements_and_excludes_1130(): void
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
                    'vat_rate_bps' => 1500,
                ],
            ],
        ]);

        $result = app(InvoiceIssuanceService::class)->issue($invoice->id);

        $this->assertFalse($result['already_issued']);
        $this->assertSame(InvoiceStatus::Issued, $result['invoice']->status);
        $this->assertDatabaseCount('posting_batches', 1);
        $this->assertDatabaseCount('posting_lines', 2);

        // Operational Sub-Ledger movements: 4420 (+1,000.00) and 2170 (+150.00)
        $this->assertDatabaseHas('posting_lines', [
            'posting_batch_id' => $result['batch']->id,
            'invoice_id' => $invoice->id,
            'source_type' => PostingSourceType::Invoice->value,
            'source_id' => $invoice->id,
            'account_code' => '4420',
            'amount_minor' => 100_000,
            'cost_center' => 'TECH-SERVICES',
            'is_passthrough' => false,
        ]);

        $this->assertDatabaseHas('posting_lines', [
            'posting_batch_id' => $result['batch']->id,
            'invoice_id' => $invoice->id,
            'source_type' => PostingSourceType::Invoice->value,
            'source_id' => $invoice->id,
            'account_code' => '2170',
            'amount_minor' => 15_000,
            'cost_center' => 'TECH-SERVICES',
            'is_passthrough' => false,
        ]);

        // 1130 MUST NEVER be persisted in operational Sub-Ledger posting_lines
        $this->assertDatabaseMissing('posting_lines', [
            'account_code' => '1130',
        ]);

        // Illustrative Accounting Interpretation MUST derive 1130 Debit 1,150 / 4420 Credit 1,000 / 2170 Credit 150
        $interpretation = app(AccountingInterpretationService::class)->forInvoice($result['invoice']);
        $this->assertTrue($interpretation['is_illustrative_only']);
        $this->assertFalse($interpretation['persisted_as_gl']);
        $this->assertTrue($interpretation['is_balanced']);
        $this->assertSame(115_000, $interpretation['total_debit_minor']);
        $this->assertSame(115_000, $interpretation['total_credit_minor']);

        $byCode = collect($interpretation['entries'])->keyBy('account_code');
        $this->assertSame(115_000, $byCode['1130']['debit_minor']);
        $this->assertSame(100_000, $byCode['4420']['credit_minor']);
        $this->assertSame(15_000, $byCode['2170']['credit_minor']);
    }

    public function test_issuing_an_invoice_twice_does_not_generate_duplicate_movements(): void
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

        $issuer = app(InvoiceIssuanceService::class);
        $first = $issuer->issue($invoice->id);
        $second = $issuer->issue($invoice->id);

        $this->assertFalse($first['already_issued']);
        $this->assertTrue($second['already_issued']);
        $this->assertSame($first['batch']->id, $second['batch']->id);

        $this->assertSame(1, PostingBatch::query()->count());
        $this->assertSame(2, PostingLine::query()->count());
    }

    public function test_owner_passthrough_amounts_are_excluded_from_revenue_reports(): void
    {
        $invoice = app(InvoiceCreationService::class)->create([
            'customer_id' => $this->customer->id,
            'lines' => [
                [
                    'description' => 'Property Management Fee',
                    'quantity' => 1,
                    'unit_price_minor' => 200_000, // SAR 2,000.00
                    'account_code' => '4210',
                    'cost_center' => 'PROP-OPS',
                    'is_passthrough' => false,
                    'tax_treatment' => TaxTreatment::Taxable->value,
                    'vat_rate_bps' => 1500,
                ],
                [
                    'description' => 'Owner Rent Pass-through',
                    'quantity' => 1,
                    'unit_price_minor' => 1_000_000, // SAR 10,000.00
                    'account_code' => '2190',
                    'cost_center' => 'OWNER-TRUST',
                    'is_passthrough' => true,
                    'tax_treatment' => TaxTreatment::OutOfScope->value,
                    'vat_rate_bps' => 0,
                ],
            ],
        ]);

        app(InvoiceIssuanceService::class)->issue($invoice->id);

        $summary = app(FinancialDashboardService::class)->summary();

        // Net revenue includes ONLY 4210 (200,000), NOT 2190 (1,000,000)
        $this->assertSame(200_000, $summary['net_revenue_minor']);
        // Output VAT is 15% of 200,000 = 30,000
        $this->assertSame(30_000, $summary['output_vat_minor']);
        // Owner payables tracked separately
        $this->assertSame(1_000_000, $summary['owner_payables_minor']);
    }

    public function test_every_financial_movement_is_traceable_to_its_source_document(): void
    {
        $invoice = app(InvoiceCreationService::class)->create([
            'customer_id' => $this->customer->id,
            'lines' => [
                [
                    'description' => 'Commercial Rental',
                    'quantity' => 1,
                    'unit_price_minor' => 500_000,
                    'account_code' => '4320',
                    'cost_center' => 'COMMERCIAL',
                    'tax_treatment' => TaxTreatment::Taxable->value,
                ],
            ],
        ]);

        $issued = app(InvoiceIssuanceService::class)->issue($invoice->id);
        $lines = PostingLine::query()->with(['batch', 'invoice'])->get();

        $this->assertCount(2, $lines);
        foreach ($lines as $line) {
            $this->assertSame($issued['batch']->id, $line->posting_batch_id);
            $this->assertSame($invoice->id, $line->invoice_id);
            $this->assertSame(PostingSourceType::Invoice, $line->source_type);
            $this->assertSame($invoice->id, $line->source_id);
            $this->assertSame($invoice->invoice_number, $line->invoice->invoice_number);
            $this->assertSame($invoice->id, $line->batch->sourceDocument()?->id);
        }
    }
}
