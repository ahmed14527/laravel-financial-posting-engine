<?php

namespace Tests\Feature;

use App\Enums\CreditNoteStatus;
use App\Enums\InvoiceCreditStatus;
use App\Enums\PostingSourceType;
use App\Enums\TaxTreatment;
use App\Exceptions\DuplicateCreditNoteException;
use App\Exceptions\InvalidDocumentStateException;
use App\Models\Customer;
use App\Models\PostingLine;
use App\Services\AccountingInterpretationService;
use App\Services\CreditNoteIssuanceService;
use App\Services\FinancialDashboardService;
use App\Services\InvoiceCreationService;
use App\Services\InvoiceIssuanceService;
use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditNoteWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccountSeeder::class);

        $this->customer = Customer::query()->create([
            'code' => 'CUST-9002',
            'name' => 'شركة اختبار الإشعارات الدائنة',
        ]);
    }

    public function test_credit_note_creates_negative_movements_and_preserves_original_invoice_history(): void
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

        $issuedInvoice = app(InvoiceIssuanceService::class)->issue($invoice->id);
        $originalLinesBefore = PostingLine::query()
            ->where('posting_batch_id', $issuedInvoice['batch']->id)
            ->orderBy('id')
            ->get()
            ->map(fn (PostingLine $l) => [
                'id' => $l->id,
                'account_code' => $l->account_code,
                'amount_minor' => $l->amount_minor,
                'source_type' => $l->source_type->value,
                'source_id' => $l->source_id,
            ])
            ->all();

        $cnResult = app(CreditNoteIssuanceService::class)->createAndIssue(
            invoiceId: $invoice->id,
            reason: 'إلغاء كامل للفاتورة بناءً على طلب العميل',
        );

        $creditNote = $cnResult['credit_note'];
        $cnBatch = $cnResult['batch'];

        $this->assertSame(CreditNoteStatus::Issued, $creditNote->status);
        $this->assertSame(InvoiceCreditStatus::Credited, $invoice->fresh()->credit_status);

        // Reversal movements recorded as NEW negative lines under credit_note source
        $this->assertDatabaseHas('posting_lines', [
            'posting_batch_id' => $cnBatch->id,
            'invoice_id' => $invoice->id,
            'source_type' => PostingSourceType::CreditNote->value,
            'source_id' => $creditNote->id,
            'account_code' => '4420',
            'amount_minor' => -100_000,
        ]);

        $this->assertDatabaseHas('posting_lines', [
            'posting_batch_id' => $cnBatch->id,
            'invoice_id' => $invoice->id,
            'source_type' => PostingSourceType::CreditNote->value,
            'source_id' => $creditNote->id,
            'account_code' => '2170',
            'amount_minor' => -15_000,
        ]);

        // Original invoice movements MUST remain completely unchanged
        $originalLinesAfter = PostingLine::query()
            ->where('posting_batch_id', $issuedInvoice['batch']->id)
            ->orderBy('id')
            ->get()
            ->map(fn (PostingLine $l) => [
                'id' => $l->id,
                'account_code' => $l->account_code,
                'amount_minor' => $l->amount_minor,
                'source_type' => $l->source_type->value,
                'source_id' => $l->source_id,
            ])
            ->all();

        $this->assertSame($originalLinesBefore, $originalLinesAfter);

        // Net revenue & output VAT now sum to zero
        $summary = app(FinancialDashboardService::class)->summary();
        $this->assertSame(0, $summary['net_revenue_minor']);
        $this->assertSame(0, $summary['output_vat_minor']);

        // Illustrative Accounting Interpretation for credit note:
        // Debit 4420 (1,000), Debit 2170 (150), Credit 1130 (1,150)
        $interpretation = app(AccountingInterpretationService::class)->forCreditNote($creditNote);
        $this->assertTrue($interpretation['is_illustrative_only']);
        $this->assertTrue($interpretation['is_balanced']);
        $byCode = collect($interpretation['entries'])->keyBy('account_code');
        $this->assertSame(100_000, $byCode['4420']['debit_minor']);
        $this->assertSame(15_000, $byCode['2170']['debit_minor']);
        $this->assertSame(115_000, $byCode['1130']['credit_minor']);
    }

    public function test_credit_note_against_draft_invoice_is_rejected(): void
    {
        $draftInvoice = app(InvoiceCreationService::class)->create([
            'customer_id' => $this->customer->id,
            'lines' => [
                [
                    'description' => 'Draft Service',
                    'quantity' => 1,
                    'unit_price_minor' => 50_000,
                    'account_code' => '4420',
                    'cost_center' => 'GENERAL',
                    'tax_treatment' => TaxTreatment::Taxable->value,
                ],
            ],
        ]);

        $this->expectException(InvalidDocumentStateException::class);

        app(CreditNoteIssuanceService::class)->createAndIssue(
            invoiceId: $draftInvoice->id,
            reason: 'محاولة إشعار دائن على فاتورة مسودة',
        );
    }

    public function test_multiple_full_credit_notes_against_same_invoice_are_rejected(): void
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

        app(InvoiceIssuanceService::class)->issue($invoice->id);

        $creditService = app(CreditNoteIssuanceService::class);
        $creditService->createAndIssue($invoice->id, 'الإشعار الدائن الأول الكامل');

        $this->expectException(DuplicateCreditNoteException::class);

        $creditService->createAndIssue($invoice->id, 'محاولة إصدار إشعار دائن ثانٍ');
    }
}
