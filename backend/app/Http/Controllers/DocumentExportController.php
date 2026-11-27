<?php

namespace App\Http\Controllers;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Services\AccountingInterpretationService;
use App\Services\FinancialCsvExportService;
use App\Services\FinancialDocumentPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentExportController extends Controller
{
    public function printInvoice(
        Invoice $invoice,
        AccountingInterpretationService $interpretationService,
    ): View {
        $invoice->load([
            'customer',
            'lines.account',
            'postingBatches.lines.account',
        ]);

        return view('documents.print.invoice', [
            'invoice' => $invoice,
            'interpretation' => $interpretationService->forInvoice($invoice),
        ]);
    }

    public function downloadInvoicePdf(
        Request $request,
        Invoice $invoice,
        FinancialDocumentPdfService $pdfService,
    ): Response {
        $pdfBinary = $pdfService->renderInvoicePdf($invoice);
        $filename = $pdfService->invoiceFilename($invoice);
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportInvoiceCsv(
        Invoice $invoice,
        FinancialCsvExportService $csvService,
    ): StreamedResponse {
        return $csvService->exportSingleInvoice($invoice);
    }

    public function exportInvoicesCsv(
        Request $request,
        FinancialCsvExportService $csvService,
    ): StreamedResponse {
        return $csvService->exportInvoices($request->string('status')->toString() ?: null);
    }

    public function printCreditNote(
        CreditNote $creditNote,
        AccountingInterpretationService $interpretationService,
    ): View {
        $creditNote->load([
            'customer',
            'invoice.lines.account',
            'invoice.invoicePostingBatch.lines.account',
            'postingBatch.lines.account',
        ]);

        return view('documents.print.credit-note', [
            'creditNote' => $creditNote,
            'interpretation' => $interpretationService->forCreditNote($creditNote),
        ]);
    }

    public function downloadCreditNotePdf(
        Request $request,
        CreditNote $creditNote,
        FinancialDocumentPdfService $pdfService,
    ): Response {
        $pdfBinary = $pdfService->renderCreditNotePdf($creditNote);
        $filename = $pdfService->creditNoteFilename($creditNote);
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportCreditNotesCsv(FinancialCsvExportService $csvService): StreamedResponse
    {
        return $csvService->exportCreditNotes();
    }

    public function exportPostingsCsv(
        Request $request,
        FinancialCsvExportService $csvService,
    ): StreamedResponse {
        return $csvService->exportPostings([
            'source_type' => $request->string('source_type')->toString(),
            'account_code' => $request->string('account_code')->toString(),
            'cost_center' => $request->string('cost_center')->toString(),
            'passthrough' => $request->string('passthrough')->toString(),
        ]);
    }
}
