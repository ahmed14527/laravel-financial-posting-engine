<?php

namespace App\Http\Controllers;

use App\Http\Requests\IssueCreditNoteRequest;
use App\Http\Requests\StoreCreditNoteRequest;
use App\Models\AuditLog;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Services\AccountingInterpretationService;
use App\Services\CreditNoteIssuanceService;
use App\Services\IdempotencyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CreditNoteController extends Controller
{
    public function index(): View
    {
        $creditNotes = CreditNote::query()
            ->with(['invoice', 'customer', 'postingBatch'])
            ->latest('id')
            ->paginate(15);

        return view('credit-notes.index', [
            'creditNotes' => $creditNotes,
        ]);
    }

    public function create(Invoice $invoice): View|RedirectResponse
    {
        if (! $invoice->canBeCredited()) {
            return redirect()
                ->route('invoices.show', $invoice)
                ->with('error', $invoice->isCredited()
                    ? 'تم إصدار إشعار دائن كامل لهذه الفاتورة مسبقاً.'
                    : 'لا يمكن إنشاء إشعار دائن لفاتورة غير مُصدرة.');
        }

        $invoice->load(['customer', 'lines.account', 'invoicePostingBatch.lines.account']);

        return view('credit-notes.create', [
            'invoice' => $invoice,
        ]);
    }

    public function store(
        StoreCreditNoteRequest $request,
        Invoice $invoice,
        CreditNoteIssuanceService $creditNoteService,
    ): RedirectResponse {
        $issueNow = $request->boolean('issue_now', true);

        if ($issueNow) {
            $result = $creditNoteService->createAndIssue(
                invoiceId: $invoice->id,
                reason: (string) $request->validated('reason'),
                actor: 'web-ui',
            );

            return redirect()
                ->route('credit-notes.show', $result['credit_note'])
                ->with('success', "تم إنشاء وإصدار الإشعار الدائن {$result['credit_note']->credit_note_number} وعكس الحركات المالية بالدفعة {$result['batch']->batch_number}.");
        }

        $creditNote = $creditNoteService->createDraft(
            invoiceId: $invoice->id,
            reason: (string) $request->validated('reason'),
            actor: 'web-ui',
        );

        return redirect()
            ->route('credit-notes.show', $creditNote)
            ->with('success', "تم إنشاء مسودة الإشعار الدائن {$creditNote->credit_note_number}. يمكنك إصداره الآن لعكس الحركات المالية.");
    }

    public function show(CreditNote $creditNote, AccountingInterpretationService $interpretationService): View
    {
        $creditNote->load([
            'customer',
            'invoice.lines.account',
            'invoice.invoicePostingBatch.lines.account',
            'postingBatch.lines.account',
        ]);

        $auditLogs = AuditLog::query()
            ->where(function ($query) use ($creditNote): void {
                $query->where(fn ($q) => $q->where('entity_type', 'credit_note')->where('entity_id', $creditNote->id));

                if ($creditNote->postingBatch !== null) {
                    $query->orWhere(fn ($q) => $q->where('entity_type', 'posting_batch')->where('entity_id', $creditNote->postingBatch->id));
                }
            })
            ->latest('id')
            ->limit(20)
            ->get();

        return view('credit-notes.show', [
            'creditNote' => $creditNote,
            'interpretation' => $interpretationService->forCreditNote($creditNote),
            'auditLogs' => $auditLogs,
        ]);
    }

    public function issue(
        IssueCreditNoteRequest $request,
        CreditNote $creditNote,
        IdempotencyService $idempotencyService,
        CreditNoteIssuanceService $creditNoteService,
    ): RedirectResponse {
        $idempotencyKey = $request->resolvedIdempotencyKey();

        if ($idempotencyKey !== null) {
            $idempotentResult = $idempotencyService->execute(
                idempotencyKey: $idempotencyKey,
                operation: 'credit_note.issue',
                payloadFingerprint: ['credit_note_id' => $creditNote->id],
                callback: function () use ($creditNote, $creditNoteService): array {
                    $result = $creditNoteService->issue($creditNote->id, actor: 'web-ui');

                    return [
                        'status_code' => 200,
                        'resource_type' => 'credit_note',
                        'resource_id' => $creditNote->id,
                        'body' => [
                            'credit_note_id' => $result['credit_note']->id,
                            'posting_batch_number' => $result['batch']->batch_number,
                            'already_issued' => $result['already_issued'],
                        ],
                    ];
                },
                actor: 'web-ui',
            );

            $batchNumber = $idempotentResult['body']['posting_batch_number'] ?? '';

            return redirect()
                ->route('credit-notes.show', $creditNote)
                ->with('success', "تم إصدار الإشعار الدائن بنجاح (الدفعة: {$batchNumber}).");
        }

        $result = $creditNoteService->issue($creditNote->id, actor: 'web-ui');

        return redirect()
            ->route('credit-notes.show', $creditNote)
            ->with('success', "تم إصدار الإشعار الدائن {$creditNote->credit_note_number} وترحيل حركات العكس بالدفعة {$result['batch']->batch_number}.");
    }
}
