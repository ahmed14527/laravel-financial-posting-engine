<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IssueInvoiceRequest;
use App\Http\Requests\StoreInvoiceRequest;
use App\Models\Invoice;
use App\Services\AccountingInterpretationService;
use App\Services\IdempotencyService;
use App\Services\InvoiceCreationService;
use App\Services\InvoiceIssuanceService;
use Illuminate\Http\JsonResponse;

class InvoiceApiController extends Controller
{
    public function index(): JsonResponse
    {
        $invoices = Invoice::query()
            ->with(['customer', 'lines', 'invoicePostingBatch'])
            ->latest('id')
            ->paginate(20);

        return response()->json($invoices);
    }

    public function store(StoreInvoiceRequest $request, InvoiceCreationService $creationService): JsonResponse
    {
        $invoice = $creationService->create($request->validated(), actor: 'api');

        return response()->json([
            'data' => $invoice,
        ], 201);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        $invoice->load(['customer', 'lines.account', 'postingBatches.lines.account', 'creditNotes']);

        return response()->json([
            'data' => $invoice,
        ]);
    }

    public function issue(
        IssueInvoiceRequest $request,
        Invoice $invoice,
        IdempotencyService $idempotencyService,
        InvoiceIssuanceService $issuanceService,
    ): JsonResponse {
        $idempotencyKey = $request->resolvedIdempotencyKey();
        $payloadFingerprint = [
            'invoice_id' => $invoice->id,
            'issue_note' => $request->input('issue_note'),
        ];

        $executeIssue = function () use ($invoice, $issuanceService): array {
            $result = $issuanceService->issue($invoice->id, actor: 'api');

            return [
                'status_code' => 200,
                'resource_type' => 'invoice',
                'resource_id' => $result['invoice']->id,
                'body' => [
                    'data' => [
                        'invoice' => [
                            'id' => $result['invoice']->id,
                            'invoice_number' => $result['invoice']->invoice_number,
                            'status' => $result['invoice']->status->value,
                            'credit_status' => $result['invoice']->credit_status->value,
                            'currency' => $result['invoice']->currency,
                            'subtotal_minor' => $result['invoice']->subtotal_minor,
                            'vat_total_minor' => $result['invoice']->vat_total_minor,
                            'total_minor' => $result['invoice']->total_minor,
                            'issued_at' => $result['invoice']->issued_at?->toIso8601String(),
                        ],
                        'posting_batch' => [
                            'id' => $result['batch']->id,
                            'batch_number' => $result['batch']->batch_number,
                            'source_type' => $result['batch']->source_type->value,
                            'source_id' => $result['batch']->source_id,
                            'status' => $result['batch']->status->value,
                            'lines' => $result['batch']->lines->map(fn ($line) => [
                                'id' => $line->id,
                                'account_code' => $line->account_code,
                                'amount_minor' => $line->amount_minor,
                                'cost_center' => $line->cost_center,
                                'is_passthrough' => $line->is_passthrough,
                            ])->values()->all(),
                        ],
                        'already_issued' => $result['already_issued'],
                    ],
                ],
            ];
        };

        if ($idempotencyKey !== null) {
            $response = $idempotencyService->execute(
                idempotencyKey: $idempotencyKey,
                operation: 'invoice.issue',
                payloadFingerprint: $payloadFingerprint,
                callback: $executeIssue,
                actor: 'api',
            );

            return response()
                ->json($response['body'], $response['status_code'])
                ->header('X-Idempotent-Replayed', $response['replayed'] ? 'true' : 'false');
        }

        $result = $executeIssue();

        return response()->json($result['body'], $result['status_code']);
    }

    public function accountingInterpretation(
        Invoice $invoice,
        AccountingInterpretationService $interpretationService,
    ): JsonResponse {
        return response()->json([
            'data' => $interpretationService->forInvoice($invoice),
        ]);
    }
}
