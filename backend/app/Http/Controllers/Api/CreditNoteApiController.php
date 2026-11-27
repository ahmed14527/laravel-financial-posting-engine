<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IssueCreditNoteRequest;
use App\Http\Requests\StoreCreditNoteRequest;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Services\AccountingInterpretationService;
use App\Services\CreditNoteIssuanceService;
use App\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;

class CreditNoteApiController extends Controller
{
    public function store(
        StoreCreditNoteRequest $request,
        Invoice $invoice,
        CreditNoteIssuanceService $creditNoteService,
    ): JsonResponse {
        $issueNow = $request->boolean('issue_now', true);

        if ($issueNow) {
            $result = $creditNoteService->createAndIssue(
                invoiceId: $invoice->id,
                reason: (string) $request->validated('reason'),
                actor: 'api',
            );

            return response()->json([
                'data' => [
                    'credit_note' => $result['credit_note'],
                    'posting_batch' => $result['batch'],
                ],
            ], 201);
        }

        $creditNote = $creditNoteService->createDraft(
            invoiceId: $invoice->id,
            reason: (string) $request->validated('reason'),
            actor: 'api',
        );

        return response()->json([
            'data' => [
                'credit_note' => $creditNote,
            ],
        ], 201);
    }

    public function show(CreditNote $creditNote): JsonResponse
    {
        $creditNote->load(['customer', 'invoice', 'postingBatch.lines.account']);

        return response()->json([
            'data' => $creditNote,
        ]);
    }

    public function issue(
        IssueCreditNoteRequest $request,
        CreditNote $creditNote,
        IdempotencyService $idempotencyService,
        CreditNoteIssuanceService $creditNoteService,
    ): JsonResponse {
        $idempotencyKey = $request->resolvedIdempotencyKey();

        $executeIssue = function () use ($creditNote, $creditNoteService): array {
            $result = $creditNoteService->issue($creditNote->id, actor: 'api');

            return [
                'status_code' => 200,
                'resource_type' => 'credit_note',
                'resource_id' => $result['credit_note']->id,
                'body' => [
                    'data' => [
                        'credit_note' => [
                            'id' => $result['credit_note']->id,
                            'credit_note_number' => $result['credit_note']->credit_note_number,
                            'invoice_id' => $result['credit_note']->invoice_id,
                            'status' => $result['credit_note']->status->value,
                            'total_minor' => $result['credit_note']->total_minor,
                        ],
                        'posting_batch' => [
                            'id' => $result['batch']->id,
                            'batch_number' => $result['batch']->batch_number,
                            'source_type' => $result['batch']->source_type->value,
                            'source_id' => $result['batch']->source_id,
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
                operation: 'credit_note.issue',
                payloadFingerprint: ['credit_note_id' => $creditNote->id],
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
        CreditNote $creditNote,
        AccountingInterpretationService $interpretationService,
    ): JsonResponse {
        return response()->json([
            'data' => $interpretationService->forCreditNote($creditNote),
        ]);
    }
}
