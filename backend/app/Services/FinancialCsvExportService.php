<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PostingSourceType;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\PostingLine;
use App\Support\Money;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialCsvExportService
{
    private const string UTF8_BOM = "\xEF\xBB\xBF";

    public function exportInvoices(?string $statusFilter = null): StreamedResponse
    {
        $filename = 'invoices-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($statusFilter): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, self::UTF8_BOM);

            fputcsv($handle, [
                'رقم الفاتورة',
                'رمز العميل',
                'اسم العميل',
                'الحالة',
                'حالة الإشعار الدائن',
                'تاريخ الفاتورة',
                'تاريخ الإصدار الفعلي',
                'العملة',
                'الصافي (SAR)',
                'ضريبة القيمة المضافة (SAR)',
                'الإجمالي (SAR)',
                'الإجمالي (هللة)',
                'رقم دفعة الترحيل',
            ]);

            Invoice::query()
                ->with(['customer', 'invoicePostingBatch'])
                ->when(
                    in_array($statusFilter, [InvoiceStatus::Draft->value, InvoiceStatus::Issued->value], true),
                    fn ($q) => $q->where('status', $statusFilter)
                )
                ->orderBy('id')
                ->chunk(200, function ($invoices) use ($handle): void {
                    foreach ($invoices as $invoice) {
                        fputcsv($handle, [
                            $invoice->invoice_number,
                            $invoice->customer?->code ?? '',
                            $this->sanitizeCsvText($invoice->customer?->name ?? ''),
                            $invoice->status->labelAr(),
                            $invoice->credit_status->labelAr(),
                            $invoice->issue_date?->format('Y-m-d') ?? '',
                            $invoice->issued_at?->format('Y-m-d H:i:s') ?? '',
                            $invoice->currency,
                            Money::formatDecimal($invoice->subtotal_minor),
                            Money::formatDecimal($invoice->vat_total_minor),
                            Money::formatDecimal($invoice->total_minor),
                            $invoice->total_minor,
                            $invoice->invoicePostingBatch?->batch_number ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportSingleInvoice(Invoice $invoice): StreamedResponse
    {
        $invoice->load(['customer', 'lines.account', 'invoicePostingBatch']);
        $safeNumber = preg_replace('/[^A-Za-z0-9\-_]/', '_', $invoice->invoice_number);
        $filename = "{$safeNumber}.csv";

        return response()->streamDownload(function () use ($invoice): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, self::UTF8_BOM);

            fputcsv($handle, [
                'رقم الفاتورة',
                'العميل',
                'الحالة',
                'رقم السطر',
                'وصف البند',
                'رقم الحساب',
                'اسم الحساب',
                'مركز التكلفة',
                'مبلغ عابر',
                'المعاملة الضريبية',
                'نسبة الضريبة',
                'الكمية',
                'سعر الوحدة (SAR)',
                'الصافي (SAR)',
                'قيمة الضريبة (SAR)',
                'الإجمالي (SAR)',
                'دفعة الترحيل',
            ]);

            foreach ($invoice->lines as $line) {
                fputcsv($handle, [
                    $invoice->invoice_number,
                    $this->sanitizeCsvText($invoice->customer?->name ?? ''),
                    $invoice->status->labelAr(),
                    $line->line_number,
                    $this->sanitizeCsvText($line->description),
                    $line->account_code,
                    $this->sanitizeCsvText($line->account?->name_ar ?? ''),
                    $line->cost_center,
                    $line->is_passthrough ? 'نعم' : 'لا',
                    $line->tax_treatment->labelAr(),
                    Money::formatBpsAsPercent($line->vat_rate_bps),
                    $line->quantity,
                    Money::formatDecimal($line->unit_price_minor),
                    Money::formatDecimal($line->net_amount_minor),
                    Money::formatDecimal($line->vat_amount_minor),
                    Money::formatDecimal($line->gross_amount_minor),
                    $invoice->invoicePostingBatch?->batch_number ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportCreditNotes(): StreamedResponse
    {
        $filename = 'credit-notes-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, self::UTF8_BOM);

            fputcsv($handle, [
                'رقم الإشعار الدائن',
                'الفاتورة الأصلية',
                'العميل',
                'الحالة',
                'السبب',
                'تاريخ الإصدار',
                'العملة',
                'الصافي المعكوس (SAR)',
                'الضريبة المعكوسة (SAR)',
                'الإجمالي المعكوس (SAR)',
                'رقم دفعة العكس',
            ]);

            CreditNote::query()
                ->with(['invoice', 'customer', 'postingBatch'])
                ->orderBy('id')
                ->chunk(200, function ($creditNotes) use ($handle): void {
                    foreach ($creditNotes as $cn) {
                        fputcsv($handle, [
                            $cn->credit_note_number,
                            $cn->invoice?->invoice_number ?? '',
                            $this->sanitizeCsvText($cn->customer?->name ?? ''),
                            $cn->status->labelAr(),
                            $this->sanitizeCsvText($cn->reason),
                            $cn->issued_at?->format('Y-m-d H:i:s') ?? '',
                            $cn->currency,
                            Money::formatDecimal(-$cn->subtotal_minor),
                            Money::formatDecimal(-$cn->vat_total_minor),
                            Money::formatDecimal(-$cn->total_minor),
                            $cn->postingBatch?->batch_number ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  array{source_type?: string, account_code?: string, cost_center?: string, passthrough?: string}  $filters
     */
    public function exportPostings(array $filters = []): StreamedResponse
    {
        $filename = 'sub-ledger-postings-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($filters): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, self::UTF8_BOM);

            fputcsv($handle, [
                'رقم الحركة',
                'رقم الدفعة',
                'نوع المصدر',
                'معرف المصدر',
                'رقم الفاتورة المرتبطة',
                'رقم الحساب',
                'اسم الحساب',
                'مركز التكلفة',
                'مبلغ عابر',
                'المبلغ (SAR)',
                'المبلغ (هللة)',
                'الوصف',
                'وقت الترحيل',
            ]);

            $sourceType = (string) ($filters['source_type'] ?? '');
            $accountCode = (string) ($filters['account_code'] ?? '');
            $costCenter = (string) ($filters['cost_center'] ?? '');
            $passthrough = (string) ($filters['passthrough'] ?? '');

            PostingLine::query()
                ->with(['batch', 'account', 'invoice'])
                ->when(
                    in_array($sourceType, [PostingSourceType::Invoice->value, PostingSourceType::CreditNote->value], true),
                    fn ($q) => $q->where('source_type', $sourceType)
                )
                ->when($accountCode !== '', fn ($q) => $q->where('account_code', $accountCode))
                ->when($costCenter !== '', fn ($q) => $q->where('cost_center', $costCenter))
                ->when($passthrough === '1', fn ($q) => $q->where('is_passthrough', true))
                ->when($passthrough === '0', fn ($q) => $q->where('is_passthrough', false))
                ->orderBy('id')
                ->chunk(200, function ($lines) use ($handle): void {
                    foreach ($lines as $line) {
                        fputcsv($handle, [
                            $line->id,
                            $line->batch?->batch_number ?? '',
                            $line->source_type->value,
                            $line->source_id,
                            $line->invoice?->invoice_number ?? '',
                            $line->account_code,
                            $this->sanitizeCsvText($line->account?->name_ar ?? ''),
                            $line->cost_center,
                            $line->is_passthrough ? 'نعم' : 'لا',
                            Money::formatDecimal($line->amount_minor),
                            $line->amount_minor,
                            $this->sanitizeCsvText($line->description ?? ''),
                            $line->created_at?->format('Y-m-d H:i:s') ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Mitigate CSV/Excel formula injection on free-text cells.
     */
    private function sanitizeCsvText(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
