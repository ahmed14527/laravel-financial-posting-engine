<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\TaxTreatment;
use App\Models\Customer;
use App\Models\PostingBatch;
use App\Models\PostingLine;
use App\Services\InvoiceCreationService;
use Database\Seeders\AccountSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Executes REAL concurrent OS processes against PostgreSQL (no single-transaction RefreshDatabase mock)
 * to verify row-level locking, PostgreSQL partial unique index, savepoint recovery, and concurrent idempotency.
 */
class ConcurrentInvoiceIssuanceTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccountSeeder::class);
    }

    protected function tearDown(): void
    {
        DB::statement('TRUNCATE TABLE audit_logs, idempotency_keys, posting_lines, posting_batches, credit_notes, invoice_lines, invoices, customers, document_sequences, accounts RESTART IDENTITY CASCADE');
        parent::tearDown();
    }

    public function test_concurrent_invoice_issuance_processes_cannot_create_duplicate_posting_batches(): void
    {
        $customer = Customer::query()->create([
            'code' => 'CUST-CONC-1',
            'name' => 'شركة اختبار التزامن',
        ]);

        $invoice = app(InvoiceCreationService::class)->create([
            'customer_id' => $customer->id,
            'lines' => [
                [
                    'description' => 'Backend Services (Concurrency Test)',
                    'quantity' => 1,
                    'unit_price_minor' => 100_000,
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'tax_treatment' => TaxTreatment::Taxable->value,
                ],
            ],
        ]);

        $results = $this->runConcurrentIssuanceWorkers($invoice->id, workerCount: 5, sharedIdempotencyKey: null);

        $this->assertCount(5, $results);

        $batchIds = [];
        foreach ($results as $res) {
            $this->assertSame(0, $res['exit_code'], 'Worker failed: '.$res['stderr'].' | '.$res['stdout']);
            $decoded = json_decode(trim($res['stdout']), true, 512, JSON_THROW_ON_ERROR);
            $batchIds[] = $decoded['batch_id'];
        }

        // All 5 concurrent workers MUST converge on the EXACT SAME single posting batch
        $this->assertCount(1, array_unique($batchIds));
        $this->assertSame(1, PostingBatch::query()->where('invoice_id', $invoice->id)->count());
        $this->assertSame(2, PostingLine::query()->where('invoice_id', $invoice->id)->count());
        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);
    }

    public function test_concurrent_requests_with_identical_idempotency_key_converge_without_duplicates(): void
    {
        $customer = Customer::query()->create([
            'code' => 'CUST-CONC-2',
            'name' => 'شركة اختبار التزامن مع مفتاح عدم التكرار',
        ]);

        $invoice = app(InvoiceCreationService::class)->create([
            'customer_id' => $customer->id,
            'lines' => [
                [
                    'description' => 'Backend Services (Concurrent Idempotency)',
                    'quantity' => 1,
                    'unit_price_minor' => 100_000,
                    'account_code' => '4420',
                    'cost_center' => 'TECH-SERVICES',
                    'tax_treatment' => TaxTreatment::Taxable->value,
                ],
            ],
        ]);

        $sharedKey = 'concurrent-shared-idem-key-'.$invoice->id;
        $results = $this->runConcurrentIssuanceWorkers($invoice->id, workerCount: 4, sharedIdempotencyKey: $sharedKey);

        $this->assertCount(4, $results);

        $batchIds = [];
        $replayedCount = 0;

        foreach ($results as $res) {
            $this->assertSame(0, $res['exit_code'], 'Worker failed: '.$res['stderr'].' | '.$res['stdout']);
            $decoded = json_decode(trim($res['stdout']), true, 512, JSON_THROW_ON_ERROR);
            $batchIds[] = $decoded['body']['batch_id'];
            if (($decoded['replayed'] ?? false) === true) {
                $replayedCount++;
            }
        }

        $this->assertCount(1, array_unique($batchIds));
        $this->assertSame(3, $replayedCount);
        $this->assertSame(1, PostingBatch::query()->where('invoice_id', $invoice->id)->count());
        $this->assertSame(2, PostingLine::query()->where('invoice_id', $invoice->id)->count());
    }

    /**
     * Spawn multiple real OS PHP processes synchronized to fire simultaneously against PostgreSQL.
     *
     * @return array<int, array{exit_code: int, stdout: string, stderr: string}>
     */
    private function runConcurrentIssuanceWorkers(int $invoiceId, int $workerCount, ?string $sharedIdempotencyKey): array
    {
        // Synchronize start 0.4s in the future so all spawned processes hit PostgreSQL simultaneously.
        $barrier = sprintf('%.6f', microtime(true) + 0.40);
        $processes = [];

        $env = array_merge($_ENV, [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => config('database.default'),
            'DB_HOST' => config('database.connections.pgsql.host'),
            'DB_PORT' => (string) config('database.connections.pgsql.port'),
            'DB_DATABASE' => config('database.connections.pgsql.database'),
            'DB_USERNAME' => config('database.connections.pgsql.username'),
            'DB_PASSWORD' => config('database.connections.pgsql.password'),
        ]);

        for ($i = 0; $i < $workerCount; $i++) {
            $cmd = [
                PHP_BINARY,
                base_path('artisan'),
                'financial:issue-invoice',
                (string) $invoiceId,
                "--wait-until={$barrier}",
            ];

            if ($sharedIdempotencyKey !== null) {
                $cmd[] = "--key={$sharedIdempotencyKey}";
            }

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];

            $proc = proc_open($cmd, $descriptors, $pipes, base_path(), $env);
            $this->assertIsResource($proc, 'Failed to spawn concurrent PHP worker process.');
            fclose($pipes[0]);

            $processes[] = [
                'proc' => $proc,
                'stdout' => $pipes[1],
                'stderr' => $pipes[2],
            ];
        }

        $results = [];
        foreach ($processes as $item) {
            $stdout = stream_get_contents($item['stdout']);
            $stderr = stream_get_contents($item['stderr']);
            fclose($item['stdout']);
            fclose($item['stderr']);
            $exitCode = proc_close($item['proc']);

            $results[] = [
                'exit_code' => $exitCode,
                'stdout' => (string) $stdout,
                'stderr' => (string) $stderr,
            ];
        }

        return $results;
    }
}
