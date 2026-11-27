<?php

namespace Tests\Feature;

use App\Enums\TaxTreatment;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\InvoiceCreationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_invoice_and_credit_note_print_views_render_in_arabic_rtl(): void
    {
        $invoice = Invoice::query()->firstOrFail();
        $creditNote = CreditNote::query()->firstOrFail();

        $this->get("/invoices/{$invoice->id}/print")
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee($invoice->invoice_number)
            ->assertSee('window.print()', false);

        $this->get("/credit-notes/{$creditNote->id}/print")
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee($creditNote->credit_note_number)
            ->assertSee('window.print()', false);
    }

    public function test_invoice_pdf_download_returns_valid_pdf_binary_with_attachment_header(): void
    {
        $invoice = Invoice::query()->firstOrFail();

        $response = $this->get("/invoices/{$invoice->id}/pdf");

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString(
            "attachment; filename=\"{$invoice->invoice_number}.pdf\"",
            (string) $response->headers->get('Content-Disposition')
        );
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertGreaterThan(5_000, strlen($response->getContent()));

        // Inline preview mode & API endpoint
        $inline = $this->get("/api/v1/invoices/{$invoice->id}/pdf?inline=1");
        $inline->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('inline;', (string) $inline->headers->get('Content-Disposition'));
    }

    public function test_credit_note_pdf_download_returns_valid_pdf_binary(): void
    {
        $creditNote = CreditNote::query()->firstOrFail();

        $response = $this->get("/credit-notes/{$creditNote->id}/pdf");

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringContainsString(
            "attachment; filename=\"{$creditNote->credit_note_number}.pdf\"",
            (string) $response->headers->get('Content-Disposition')
        );
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertGreaterThan(5_000, strlen($response->getContent()));
    }

    public function test_csv_exports_include_utf8_bom_respect_filters_and_neutralize_formula_injection(): void
    {
        // Create a customer and invoice with potential CSV formula injection payload
        $customer = Customer::query()->create([
            'code' => 'CUST-CSV-1',
            'name' => '=HYPERLINK("http://evil.test","Click")',
        ]);

        $invoice = app(InvoiceCreationService::class)->create([
            'customer_id' => $customer->id,
            'lines' => [
                [
                    'description' => '+SUM(A1:A2) Consulting',
                    'quantity' => 1,
                    'unit_price_minor' => 100_000,
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'tax_treatment' => TaxTreatment::Taxable->value,
                ],
            ],
        ]);

        // 1. Single invoice CSV
        $single = $this->get("/invoices/{$invoice->id}/csv");
        $single->assertOk();
        $singleCsv = $single->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $singleCsv);
        $this->assertStringContainsString("'=HYPERLINK(", $singleCsv);
        $this->assertStringContainsString("'+SUM(A1:A2) Consulting", $singleCsv);
        $this->assertStringContainsString('1000.00', $singleCsv);

        // 2. Filtered invoices list CSV (draft only)
        $draftList = $this->get('/invoices/export/csv?status=draft');
        $draftList->assertOk();
        $draftCsv = $draftList->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $draftCsv);
        $this->assertStringContainsString($invoice->invoice_number, $draftCsv);

        // 3. Credit notes CSV
        $cnList = $this->get('/credit-notes/export/csv');
        $cnList->assertOk();
        $cnCsv = $cnList->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $cnCsv);
        $this->assertStringContainsString('CN-', $cnCsv);

        // 4. Filtered Sub-Ledger postings CSV (API endpoint, account 2190 pass-through)
        $postings = $this->get('/api/v1/postings/export/csv?account_code=2190&passthrough=1');
        $postings->assertOk();
        $postingsCsv = $postings->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $postingsCsv);
        $this->assertStringContainsString('2190', $postingsCsv);
        $this->assertStringContainsString('15000.00', $postingsCsv);
        $this->assertStringNotContainsString(',4420,', $postingsCsv);
    }
}
