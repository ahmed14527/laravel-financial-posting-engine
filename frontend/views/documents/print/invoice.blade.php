<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>طباعة فاتورة {{ $invoice->invoice_number }}</title>
    @vite(['css/app.css'])
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #ffffff !important; }
            .print-sheet { box-shadow: none !important; border: none !important; margin: 0 !important; max-width: 100% !important; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 py-6 px-4">
    <div class="no-print max-w-4xl mx-auto mb-4 flex flex-wrap items-center justify-between gap-3 bg-slate-900 text-white px-5 py-3 rounded-xl shadow">
        <div class="text-sm">
            معاينة الطباعة العربية RTL — <span class="font-mono font-bold">{{ $invoice->invoice_number }}</span>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" onclick="window.print()" class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-xs font-bold transition cursor-pointer">
                طباعة / حفظ كـ PDF
            </button>
            <a href="{{ route('invoices.pdf', $invoice) }}" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-xs font-bold transition">
                تحميل ملف PDF مباشر
            </a>
            <a href="{{ route('invoices.show', $invoice) }}" class="px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-xs font-semibold">
                عودة للفاتورة
            </a>
        </div>
    </div>

    <div class="print-sheet max-w-4xl mx-auto bg-white rounded-xl border border-slate-200 shadow-sm p-8">
        <div class="flex items-start justify-between border-b-2 border-slate-900 pb-5 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">فاتورة عميل</h1>
                <p class="text-xs text-slate-500 mt-1">محرك الترحيل المالي — دفتر الأستاذ الفرعي التشغيلي المصنّف (Sub-Ledger)</p>
            </div>
            <div class="text-left">
                <div class="font-mono text-xl font-bold text-slate-900">{{ $invoice->invoice_number }}</div>
                <div class="mt-1 flex items-center justify-end gap-1.5">
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $invoice->isIssued() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                        {{ $invoice->status->labelAr() }}
                    </span>
                    @if ($invoice->isCredited())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-800">
                            {{ $invoice->credit_status->labelAr() }}
                        </span>
                    @endif
                </div>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 mb-6 text-sm">
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                <p class="text-xs font-bold text-slate-500 mb-1.5">بيانات العميل</p>
                <p class="font-bold text-slate-900">{{ $invoice->customer->name }}</p>
                <p class="text-xs text-slate-600 mt-1">الرمز: <span class="font-mono">{{ $invoice->customer->code }}</span></p>
                @if ($invoice->customer->vat_number)
                    <p class="text-xs text-slate-600">الرقم الضريبي: <span class="font-mono">{{ $invoice->customer->vat_number }}</span></p>
                @endif
                @if ($invoice->customer->address)
                    <p class="text-xs text-slate-600">{{ $invoice->customer->address }}</p>
                @endif
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-1 text-xs">
                <p class="font-bold text-slate-500 mb-1.5">تفاصيل المستند</p>
                <div class="flex justify-between"><span>تاريخ الفاتورة:</span><span class="font-mono font-semibold">{{ $invoice->issue_date?->format('Y-m-d') ?? '—' }}</span></div>
                <div class="flex justify-between"><span>تاريخ الاستحقاق:</span><span class="font-mono font-semibold">{{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</span></div>
                <div class="flex justify-between"><span>وقت الإصدار:</span><span class="font-mono font-semibold">{{ $invoice->issued_at?->format('Y-m-d H:i') ?? 'مسودة' }}</span></div>
                <div class="flex justify-between"><span>العملة:</span><span class="font-mono font-semibold">{{ $invoice->currency }}</span></div>
            </div>
        </div>

        <table class="min-w-full divide-y divide-slate-200 text-xs mb-6 border border-slate-200">
            <thead class="bg-slate-900 text-white">
                <tr>
                    <th class="px-3 py-2.5 text-right">#</th>
                    <th class="px-3 py-2.5 text-right">الوصف</th>
                    <th class="px-3 py-2.5 text-right">الحساب / المركز</th>
                    <th class="px-3 py-2.5 text-right">الضريبة</th>
                    <th class="px-3 py-2.5 text-left">الكمية × السعر</th>
                    <th class="px-3 py-2.5 text-left">الصافي</th>
                    <th class="px-3 py-2.5 text-left">الضريبة</th>
                    <th class="px-3 py-2.5 text-left">الإجمالي</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @foreach ($invoice->lines as $line)
                    <tr>
                        <td class="px-3 py-2.5">{{ $line->line_number }}</td>
                        <td class="px-3 py-2.5 font-medium">
                            {{ $line->description }}
                            @if ($line->is_passthrough)
                                <div class="text-[11px] text-purple-700">مبلغ عابر (مستبعد من الإيرادات)</div>
                            @endif
                        </td>
                        <td class="px-3 py-2.5">
                            <span class="font-mono font-bold">{{ $line->account_code }}</span> {{ $line->account?->name_ar }}
                            <div class="font-mono text-[11px] text-slate-500">{{ $line->cost_center }}</div>
                        </td>
                        <td class="px-3 py-2.5">
                            {{ $line->tax_treatment->labelAr() }}
                            <div class="font-mono text-[11px] text-slate-500">{{ \App\Support\Money::formatBpsAsPercent($line->vat_rate_bps) }}</div>
                        </td>
                        <td class="px-3 py-2.5 text-left font-mono">{{ $line->quantity }} × <span class="money">{{ \App\Support\Money::formatMinor($line->unit_price_minor, $invoice->currency) }}</span></td>
                        <td class="px-3 py-2.5 text-left"><span class="money">{{ \App\Support\Money::formatMinor($line->net_amount_minor, $invoice->currency) }}</span></td>
                        <td class="px-3 py-2.5 text-left"><span class="money">{{ \App\Support\Money::formatMinor($line->vat_amount_minor, $invoice->currency) }}</span></td>
                        <td class="px-3 py-2.5 text-left font-bold"><span class="money">{{ \App\Support\Money::formatMinor($line->gross_amount_minor, $invoice->currency) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="flex justify-end mb-6">
            <div class="w-80 rounded-lg border border-slate-200 overflow-hidden text-sm">
                <div class="flex justify-between px-4 py-2 border-b border-slate-100">
                    <span class="text-slate-600">الإجمالي قبل الضريبة</span>
                    <span class="money font-semibold">{{ \App\Support\Money::formatMinor($invoice->subtotal_minor, $invoice->currency) }}</span>
                </div>
                <div class="flex justify-between px-4 py-2 border-b border-slate-100">
                    <span class="text-slate-600">ضريبة القيمة المضافة</span>
                    <span class="money font-semibold">{{ \App\Support\Money::formatMinor($invoice->vat_total_minor, $invoice->currency) }}</span>
                </div>
                <div class="flex justify-between px-4 py-2.5 bg-emerald-50 font-bold text-emerald-900">
                    <span>الإجمالي النهائي</span>
                    <span class="money">{{ \App\Support\Money::formatMinor($invoice->total_minor, $invoice->currency) }}</span>
                </div>
            </div>
        </div>

        <x-accounting-interpretation :interpretation="$interpretation" title="التفسير المحاسبي المكافئ (مدين / دائن)" />

        <p class="mt-6 pt-4 border-t border-slate-200 text-[11px] text-slate-500 text-center">
            نسخة للعرض والطباعة من محرك الترحيل المالي (Sub-Ledger) — بدون تكامل أو توقيع إلكتروني مع ZATCA.
        </p>
    </div>
</body>
</html>
