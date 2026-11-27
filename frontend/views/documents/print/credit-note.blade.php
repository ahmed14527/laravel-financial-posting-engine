<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>طباعة إشعار دائن {{ $creditNote->credit_note_number }}</title>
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
            معاينة طباعة الإشعار الدائن — <span class="font-mono font-bold">{{ $creditNote->credit_note_number }}</span>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" onclick="window.print()" class="px-4 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-xs font-bold transition cursor-pointer">
                طباعة / حفظ كـ PDF
            </button>
            <a href="{{ route('credit-notes.pdf', $creditNote) }}" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-xs font-bold transition">
                تحميل ملف PDF مباشر
            </a>
            <a href="{{ route('credit-notes.show', $creditNote) }}" class="px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-xs font-semibold">
                عودة للإشعار الدائن
            </a>
        </div>
    </div>

    <div class="print-sheet max-w-4xl mx-auto bg-white rounded-xl border border-slate-200 shadow-sm p-8">
        <div class="flex items-start justify-between border-b-2 border-rose-800 pb-5 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-rose-900">إشعار دائن كامل (Credit Note)</h1>
                <p class="text-xs text-slate-500 mt-1">مرجع الفاتورة الأصلية: <span class="font-mono font-bold">{{ $creditNote->invoice->invoice_number }}</span></p>
            </div>
            <div class="text-left">
                <div class="font-mono text-xl font-bold text-slate-900">{{ $creditNote->credit_note_number }}</div>
                <span class="inline-block mt-1 px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $creditNote->isIssued() ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                    {{ $creditNote->status->labelAr() }}
                </span>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 mb-6 text-sm">
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                <p class="text-xs font-bold text-slate-500 mb-1.5">بيانات العميل</p>
                <p class="font-bold text-slate-900">{{ $creditNote->customer->name }}</p>
                <p class="text-xs text-slate-600 mt-1">الرمز: <span class="font-mono">{{ $creditNote->customer->code }}</span></p>
                @if ($creditNote->customer->vat_number)
                    <p class="text-xs text-slate-600">الرقم الضريبي: <span class="font-mono">{{ $creditNote->customer->vat_number }}</span></p>
                @endif
            </div>
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-1 text-xs">
                <p class="font-bold text-slate-500 mb-1.5">بيانات الإشعار</p>
                <div class="flex justify-between"><span>الفاتورة الأصلية:</span><span class="font-mono font-semibold">{{ $creditNote->invoice->invoice_number }}</span></div>
                <div class="flex justify-between"><span>تاريخ الإصدار:</span><span class="font-mono font-semibold">{{ $creditNote->issued_at?->format('Y-m-d H:i') ?? 'مسودة' }}</span></div>
                <div class="flex justify-between"><span>دفعة العكس:</span><span class="font-mono font-semibold">{{ $creditNote->postingBatch?->batch_number ?? '—' }}</span></div>
            </div>
        </div>

        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 mb-6 text-sm text-rose-950">
            <strong>سبب الإشعار الدائن:</strong> {{ $creditNote->reason }}
        </div>

        <table class="min-w-full divide-y divide-slate-200 text-xs mb-6 border border-slate-200">
            <thead class="bg-slate-900 text-white">
                <tr>
                    <th class="px-3 py-2.5 text-right">الحساب</th>
                    <th class="px-3 py-2.5 text-right">مركز التكلفة</th>
                    <th class="px-3 py-2.5 text-right">الوصف</th>
                    <th class="px-3 py-2.5 text-left">المبلغ المعكوس</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @foreach ($creditNote->postingBatch?->lines ?? [] as $line)
                    <tr>
                        <td class="px-3 py-2.5"><span class="font-mono font-bold">{{ $line->account_code }}</span> — {{ $line->account?->name_ar }}</td>
                        <td class="px-3 py-2.5 font-mono">{{ $line->cost_center }}</td>
                        <td class="px-3 py-2.5">{{ $line->description }}</td>
                        <td class="px-3 py-2.5 text-left font-bold text-rose-700"><span class="money">{{ \App\Support\Money::formatMinor($line->amount_minor, $creditNote->currency, true) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="flex justify-end mb-6">
            <div class="w-80 rounded-lg border border-rose-200 overflow-hidden text-sm">
                <div class="flex justify-between px-4 py-2 border-b border-rose-100">
                    <span class="text-slate-600">الصافي المعكوس</span>
                    <span class="money font-semibold">{{ \App\Support\Money::formatMinor(-$creditNote->subtotal_minor, $creditNote->currency) }}</span>
                </div>
                <div class="flex justify-between px-4 py-2 border-b border-rose-100">
                    <span class="text-slate-600">الضريبة المعكوسة</span>
                    <span class="money font-semibold">{{ \App\Support\Money::formatMinor(-$creditNote->vat_total_minor, $creditNote->currency) }}</span>
                </div>
                <div class="flex justify-between px-4 py-2.5 bg-rose-50 font-bold text-rose-900">
                    <span>إجمالي الإشعار الدائن</span>
                    <span class="money">{{ \App\Support\Money::formatMinor(-$creditNote->total_minor, $creditNote->currency) }}</span>
                </div>
            </div>
        </div>

        <x-accounting-interpretation :interpretation="$interpretation" title="التفسير المحاسبي للإشعار الدائن (مدين / دائن)" />

        <p class="mt-6 pt-4 border-t border-slate-200 text-[11px] text-slate-500 text-center">
            نسخة للعرض والطباعة — الفاتورة الأصلية وحركاتها محفوظة دون تعديل — بدون تكامل ZATCA.
        </p>
    </div>
</body>
</html>
