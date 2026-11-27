<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Enums\TaxTreatment;
use App\Http\Requests\IssueInvoiceRequest;
use App\Http\Requests\StoreInvoiceRequest;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\AccountingInterpretationService;
use App\Services\IdempotencyService;
use App\Services\InvoiceCreationService;
use App\Services\InvoiceIssuanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $statusFilter = $request->string('status')->toString();

        $invoices = Invoice::query()
            ->with(['customer', 'invoicePostingBatch'])
            ->when(
                in_array($statusFilter, [InvoiceStatus::Draft->value, InvoiceStatus::Issued->value], true),
                fn ($query) => $query->where('status', $statusFilter)
            )
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('invoices.index', [
            'invoices' => $invoices,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function create(): View
    {
        return view('invoices.create', [
            'customers' => Customer::query()->orderBy('name')->get(),
            'accounts' => Account::query()
                ->where('is_active', true)
                ->where('is_selectable_for_invoice_line', true)
                ->orderBy('code')
                ->get(),
            'taxTreatments' => TaxTreatment::cases(),
            'costCenters' => config('financial.cost_centers', []),
            'defaultVatRateBps' => (int) config('financial.default_vat_rate_bps', 1500),
        ]);
    }

    public function store(StoreInvoiceRequest $request, InvoiceCreationService $creationService): RedirectResponse
    {
        $invoice = $creationService->create($request->validated(), actor: 'web-ui');

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('success', "تم إنشاء الفاتورة المسودة {$invoice->invoice_number} بنجاح وحساب الإجماليات على الخادم.");
    }

    public function show(Invoice $invoice, AccountingInterpretationService $interpretationService): View
    {
        $invoice->load([
            'customer',
            'lines.account',
            'postingBatches.lines.account',
            'creditNotes.postingBatch.lines.account',
        ]);

        $auditLogs = AuditLog::query()
            ->where(function ($query) use ($invoice): void {
                $query->where(fn ($q) => $q->where('entity_type', 'invoice')->where('entity_id', $invoice->id));

                $batchIds = $invoice->postingBatches->pluck('id')->all();
                if ($batchIds !== []) {
                    $query->orWhere(fn ($q) => $q->where('entity_type', 'posting_batch')->whereIn('entity_id', $batchIds));
                }

                $creditNoteIds = $invoice->creditNotes->pluck('id')->all();
                if ($creditNoteIds !== []) {
                    $query->orWhere(fn ($q) => $q->where('entity_type', 'credit_note')->whereIn('entity_id', $creditNoteIds));
                }
            })
            ->latest('id')
            ->limit(20)
            ->get();

        return view('invoices.show', [
            'invoice' => $invoice,
            'interpretation' => $interpretationService->forInvoice($invoice),
            'auditLogs' => $auditLogs,
            'suggestedIdempotencyKey' => 'inv-issue-'.$invoice->id.'-'.Str::uuid()->toString(),
        ]);
    }

    public function issue(
        IssueInvoiceRequest $request,
        Invoice $invoice,
        IdempotencyService $idempotencyService,
        InvoiceIssuanceService $issuanceService,
    ): RedirectResponse {
        $idempotencyKey = $request->resolvedIdempotencyKey();

        if ($idempotencyKey !== null) {
            $idempotentResult = $idempotencyService->execute(
                idempotencyKey: $idempotencyKey,
                operation: 'invoice.issue',
                payloadFingerprint: [
                    'invoice_id' => $invoice->id,
                    'issue_note' => $request->input('issue_note'),
                ],
                callback: function () use ($invoice, $issuanceService): array {
                    $result = $issuanceService->issue($invoice->id, actor: 'web-ui');

                    return [
                        'status_code' => 200,
                        'resource_type' => 'invoice',
                        'resource_id' => $invoice->id,
                        'body' => [
                            'invoice_id' => $result['invoice']->id,
                            'invoice_number' => $result['invoice']->invoice_number,
                            'posting_batch_id' => $result['batch']->id,
                            'posting_batch_number' => $result['batch']->batch_number,
                            'already_issued' => $result['already_issued'],
                        ],
                    ];
                },
                actor: 'web-ui',
            );

            $batchNumber = $idempotentResult['body']['posting_batch_number'] ?? '';
            $message = $idempotentResult['replayed']
                ? "تمت إعادة النتيجة الأصلية بموجب مفتاح عدم التكرار (Idempotency-Key) دون إنشاء حركات مالية مكررة (الدفعة: {$batchNumber})."
                : ($idempotentResult['body']['already_issued'] ?? false
                    ? "الفاتورة مُصدرة مسبقاً ولم يتم إنشاء دفعة ترحيل جديدة (الدفعة الحالية: {$batchNumber})."
                    : "تم إصدار الفاتورة {$invoice->invoice_number} وترحيل الحركات المالية بنجاح (الدفعة: {$batchNumber}).");

            return redirect()->route('invoices.show', $invoice)->with('success', $message);
        }

        $result = $issuanceService->issue($invoice->id, actor: 'web-ui');
        $batchNumber = $result['batch']->batch_number;

        $message = $result['already_issued']
            ? "الفاتورة مُصدرة مسبقاً ولم يتم إنشاء حركات مكررة (الدفعة الحالية: {$batchNumber})."
            : "تم إصدار الفاتورة {$invoice->invoice_number} وترحيل الحركات المالية بنجاح (الدفعة: {$batchNumber}).";

        return redirect()->route('invoices.show', $invoice)->with('success', $message);
    }
}
