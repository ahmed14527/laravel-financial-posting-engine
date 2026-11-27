<?php

namespace App\Http\Controllers;

use App\Enums\CreditNoteStatus;
use App\Enums\InvoiceStatus;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Services\AccountingInterpretationService;
use Illuminate\View\View;

class AccountingInterpretationController extends Controller
{
    public function __invoke(AccountingInterpretationService $interpretationService): View
    {
        $issuedInvoices = Invoice::query()
            ->where('status', InvoiceStatus::Issued->value)
            ->with(['customer', 'lines.account'])
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (Invoice $invoice) => [
                'invoice' => $invoice,
                'interpretation' => $interpretationService->forInvoice($invoice),
            ]);

        $issuedCreditNotes = CreditNote::query()
            ->where('status', CreditNoteStatus::Issued->value)
            ->with(['customer', 'invoice'])
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (CreditNote $creditNote) => [
                'credit_note' => $creditNote,
                'interpretation' => $interpretationService->forCreditNote($creditNote),
            ]);

        return view('accounting-interpretation.index', [
            'invoiceInterpretations' => $issuedInvoices,
            'creditNoteInterpretations' => $issuedCreditNotes,
        ]);
    }
}
