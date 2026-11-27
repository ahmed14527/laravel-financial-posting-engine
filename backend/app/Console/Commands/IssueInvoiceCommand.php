<?php

namespace App\Console\Commands;

use App\Services\IdempotencyService;
use App\Services\InvoiceIssuanceService;
use Illuminate\Console\Command;
use Throwable;

class IssueInvoiceCommand extends Command
{
    protected $signature = 'financial:issue-invoice {invoiceId : Invoice ID to issue} {--key= : Optional Idempotency-Key} {--wait-until= : Optional microtime float barrier for synchronized concurrency tests}';

    protected $description = 'Issue an invoice through the Financial Posting Engine (optionally with Idempotency-Key).';

    public function handle(
        InvoiceIssuanceService $issuanceService,
        IdempotencyService $idempotencyService,
    ): int {
        $invoiceId = (int) $this->argument('invoiceId');
        $key = $this->option('key');
        $waitUntil = $this->option('wait-until');

        if (is_string($waitUntil) && is_numeric($waitUntil)) {
            $target = (float) $waitUntil;
            while (microtime(true) < $target) {
                usleep(5_000);
            }
        }

        try {
            if (is_string($key) && trim($key) !== '') {
                $res = $idempotencyService->execute(
                    idempotencyKey: trim($key),
                    operation: 'invoice.issue',
                    payloadFingerprint: ['invoice_id' => $invoiceId],
                    callback: function () use ($invoiceId, $issuanceService): array {
                        $issued = $issuanceService->issue($invoiceId, actor: 'cli-worker');

                        return [
                            'status_code' => 200,
                            'resource_type' => 'invoice',
                            'resource_id' => $issued['invoice']->id,
                            'body' => [
                                'invoice_id' => $issued['invoice']->id,
                                'batch_id' => $issued['batch']->id,
                                'batch_number' => $issued['batch']->batch_number,
                                'already_issued' => $issued['already_issued'],
                            ],
                        ];
                    },
                    actor: 'cli-worker',
                );

                $this->line(json_encode($res, JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            }

            $issued = $issuanceService->issue($invoiceId, actor: 'cli-worker');
            $this->line(json_encode([
                'invoice_id' => $issued['invoice']->id,
                'batch_id' => $issued['batch']->id,
                'batch_number' => $issued['batch']->batch_number,
                'already_issued' => $issued['already_issued'],
            ], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e::class.': '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
