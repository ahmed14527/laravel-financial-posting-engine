<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Invoice;
use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;

class FinancialDocumentPdfService
{
    public function __construct(
        private readonly AccountingInterpretationService $interpretationService,
    ) {}

    public function renderInvoicePdf(Invoice $invoice): string
    {
        $invoice->load([
            'customer',
            'lines.account',
            'postingBatches.lines.account',
        ]);

        $html = view('documents.pdf.invoice', [
            'invoice' => $invoice,
            'interpretation' => $this->interpretationService->forInvoice($invoice),
        ])->render();

        return $this->renderHtmlToPdf(
            html: $html,
            title: "فاتورة {$invoice->invoice_number}",
            footerLeft: $invoice->invoice_number,
        );
    }

    public function renderCreditNotePdf(CreditNote $creditNote): string
    {
        $creditNote->load([
            'customer',
            'invoice.lines.account',
            'invoice.invoicePostingBatch.lines.account',
            'postingBatch.lines.account',
        ]);

        $html = view('documents.pdf.credit-note', [
            'creditNote' => $creditNote,
            'interpretation' => $this->interpretationService->forCreditNote($creditNote),
        ])->render();

        return $this->renderHtmlToPdf(
            html: $html,
            title: "إشعار دائن {$creditNote->credit_note_number}",
            footerLeft: $creditNote->credit_note_number,
        );
    }

    public function invoiceFilename(Invoice $invoice): string
    {
        return preg_replace('/[^A-Za-z0-9\-_]/', '_', $invoice->invoice_number).'.pdf';
    }

    public function creditNoteFilename(CreditNote $creditNote): string
    {
        return preg_replace('/[^A-Za-z0-9\-_]/', '_', $creditNote->credit_note_number).'.pdf';
    }

    private function renderHtmlToPdf(string $html, string $title, string $footerLeft): string
    {
        $tempDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'financial-posting-mpdf';
        File::ensureDirectoryExists($tempDir);

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_top' => 14,
            'margin_right' => 14,
            'margin_bottom' => 18,
            'margin_left' => 14,
            'default_font' => 'xbriyaz',
            'default_font_size' => 10,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'tempDir' => $tempDir,
        ]);

        $mpdf->SetDirectionality('rtl');
        $mpdf->SetTitle($title);
        $mpdf->SetAuthor('Laravel Financial Posting Engine');
        $mpdf->SetHTMLFooter(
            '<div style="border-top: 1px solid #cbd5e1; padding-top: 6px; font-size: 8pt; color: #64748b; direction: rtl;">'
            .'<table width="100%"><tr>'
            .'<td style="text-align: right;">محرك الترحيل المالي (نموذج عرض — بدون تكامل ZATCA)</td>'
            .'<td style="text-align: center; font-family: monospace;">'.e($footerLeft).'</td>'
            .'<td style="text-align: left;">صفحة {PAGENO} من {nbpg}</td>'
            .'</tr></table>'
            .'</div>'
        );

        $mpdf->WriteHTML($html);

        return (string) $mpdf->Output('', 'S');
    }
}
