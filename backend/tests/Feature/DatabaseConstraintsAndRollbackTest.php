<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\PostingBatchStatus;
use App\Enums\PostingSourceType;
use App\Enums\TaxTreatment;
use App\Exceptions\ImmutableFinancialRecordException;
use App\Models\Customer;
use App\Models\PostingBatch;
use App\Models\PostingLine;
use App\Services\FinancialPostingService;
use App\Services\InvoiceCreationService;
use App\Services\InvoiceIssuanceService;
use Database\Seeders\AccountSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseConstraintsAndRollbackTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccountSeeder::class);

        $this->customer = Customer::query()->create([
            'code' => 'CUST-9004',
            'name' => 'شركة اختبار قيود MySQL',
        ]);
    }

    public function test_mysql_generated_column_unique_index_rejects_duplicate_active_posting_batch_and_allows_voided_recovery(): void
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

        $originalBatch = PostingBatch::query()->firstOrFail();

        // Verify MySQL virtual generated column active_flag = 1 on active row
        if (DB::getDriverName() === 'mysql') {
            $activeFlag = DB::table('posting_batches')->where('id', $originalBatch->id)->value('active_flag');
            $this->assertSame(1, (int) $activeFlag);
        }

        // Bypass business logic via raw DB insert to prove Layer 2 DB unique constraint rejects duplicate active batch.
        $violated = false;
        try {
            DB::transaction(function () use ($invoice): void {
                DB::table('posting_batches')->insert([
                    'batch_number' => 'PB-RAW-DUPLICATE-001',
                    'source_type' => PostingSourceType::Invoice->value,
                    'source_id' => $invoice->id,
                    'invoice_id' => $invoice->id,
                    'status' => PostingBatchStatus::Posted->value,
                    'posted_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                    'deleted_at' => null,
                ]);
            });
        } catch (UniqueConstraintViolationException|QueryException $e) {
            $violated = true;
            $this->assertStringContainsString('posting_batches_unique_active_source_idx', $e->getMessage());
        }

        $this->assertTrue($violated, 'Expected MySQL generated-column unique index to reject duplicate active posting batch.');

        // Soft-deleting (audited void) turns active_flag -> NULL, releasing uniqueness while preserving history.
        app(FinancialPostingService::class)->voidBatchAudited($originalBatch, 'اختبار العمود المولّد في MySQL', 'test');

        if (DB::getDriverName() === 'mysql') {
            $voidedFlag = DB::table('posting_batches')->where('id', $originalBatch->id)->value('active_flag');
            $this->assertNull($voidedFlag);
        }

        $replacement = app(FinancialPostingService::class)->postInvoice($invoice->fresh('lines'), 'test');
        $this->assertTrue($replacement['created']);
        $this->assertNotSame($originalBatch->id, $replacement['batch']->id);
    }

    public function test_failed_posting_transaction_leaves_zero_partial_financial_records(): void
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

        // Attempt posting inside a transaction where the second line violates FK constraint (non-existent account_code).
        $failed = false;
        try {
            DB::transaction(function () use ($invoice): void {
                app(FinancialPostingService::class)->postBatch(
                    sourceType: PostingSourceType::Invoice,
                    sourceId: $invoice->id,
                    invoiceId: $invoice->id,
                    movements: [
                        [
                            'account_code' => '4420',
                            'amount_minor' => 100_000,
                            'cost_center' => 'TECH-SERVICES',
                            'is_passthrough' => false,
                        ],
                        [
                            'account_code' => '9999-INVALID', // FK failure on second line!
                            'amount_minor' => 15_000,
                            'cost_center' => 'TECH-SERVICES',
                            'is_passthrough' => false,
                        ],
                    ],
                );
            });
        } catch (QueryException) {
            $failed = true;
        }

        $this->assertTrue($failed, 'Expected FK violation to abort the transaction.');
        $this->assertSame(0, PostingBatch::query()->count());
        $this->assertSame(0, PostingLine::query()->count());
        $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()->status);
    }

    public function test_posted_lines_are_immutable_at_both_model_and_mysql_trigger_levels(): void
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
        $line = PostingLine::query()->firstOrFail();

        // 1. Eloquent model guard
        $modelBlocked = false;
        try {
            $line->update(['amount_minor' => 1]);
        } catch (ImmutableFinancialRecordException) {
            $modelBlocked = true;
        }
        $this->assertTrue($modelBlocked);

        // 2. MySQL BEFORE UPDATE trigger guard against raw SQL UPDATE
        $dbBlockedUpdate = false;
        try {
            DB::transaction(function () use ($line): void {
                DB::table('posting_lines')->where('id', $line->id)->update(['amount_minor' => 1]);
            });
        } catch (QueryException $e) {
            $dbBlockedUpdate = true;
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }
        $this->assertTrue($dbBlockedUpdate);

        // 3. MySQL BEFORE DELETE trigger guard against raw SQL DELETE
        $dbBlockedDelete = false;
        try {
            DB::transaction(function () use ($line): void {
                DB::table('posting_lines')->where('id', $line->id)->delete();
            });
        } catch (QueryException $e) {
            $dbBlockedDelete = true;
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }
        $this->assertTrue($dbBlockedDelete);
    }
}
