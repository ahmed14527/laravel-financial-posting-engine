@extends('layouts.app')

@section('title', 'الفواتير')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">فواتير العملاء</h1>
            <p class="text-sm text-slate-600 mt-1">إنشاء المسودات وإصدارها لتوليد حركات دفتر الأستاذ الفرعي تلقائياً.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('invoices.export.csv', array_filter(['status' => $statusFilter])) }}" class="px-4 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-sm font-semibold transition">
                تصدير CSV
            </a>
            <a href="{{ route('invoices.create') }}" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition">
                + إنشاء فاتورة جديدة
            </a>
        </div>
    </div>

    <div class="flex items-center gap-2 mb-4 text-sm">
        <a href="{{ route('invoices.index') }}" class="px-3 py-1.5 rounded-lg border {{ $statusFilter === '' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300' }}">الكل</a>
        <a href="{{ route('invoices.index', ['status' => 'draft']) }}" class="px-3 py-1.5 rounded-lg border {{ $statusFilter === 'draft' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300' }}">مسودة</a>
        <a href="{{ route('invoices.index', ['status' => 'issued']) }}" class="px-3 py-1.5 rounded-lg border {{ $statusFilter === 'issued' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300' }}">مُصدرة</a>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-right font-semibold">رقم الفاتورة</th>
                        <th class="px-4 py-3 text-right font-semibold">العميل</th>
                        <th class="px-4 py-3 text-right font-semibold">الحالة</th>
                        <th class="px-4 py-3 text-right font-semibold">حالة الإشعار الدائن</th>
                        <th class="px-4 py-3 text-left font-semibold">الصافي</th>
                        <th class="px-4 py-3 text-left font-semibold">الضريبة</th>
                        <th class="px-4 py-3 text-left font-semibold">الإجمالي</th>
                        <th class="px-4 py-3 text-center font-semibold">إجراء</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($invoices as $invoice)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono font-bold text-slate-900">
                                <a href="{{ route('invoices.show', $invoice) }}" class="hover:text-emerald-700">{{ $invoice->invoice_number }}</a>
                                @if ($invoice->invoicePostingBatch)
                                    <div class="text-[11px] text-slate-400 font-normal">{{ $invoice->invoicePostingBatch->batch_number }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-800">{{ $invoice->customer->name }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $invoice->isIssued() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $invoice->status->labelAr() }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $invoice->isCredited() ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $invoice->credit_status->labelAr() }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-left"><span class="money">{{ \App\Support\Money::formatMinor($invoice->subtotal_minor, $invoice->currency) }}</span></td>
                            <td class="px-4 py-3 text-left"><span class="money">{{ \App\Support\Money::formatMinor($invoice->vat_total_minor, $invoice->currency) }}</span></td>
                            <td class="px-4 py-3 text-left font-bold"><span class="money">{{ \App\Support\Money::formatMinor($invoice->total_minor, $invoice->currency) }}</span></td>
                            <td class="px-4 py-3 text-center">
                                <div class="inline-flex items-center gap-2 text-xs">
                                    <a href="{{ route('invoices.show', $invoice) }}" class="text-emerald-700 hover:underline font-semibold">التفاصيل</a>
                                    <span class="text-slate-300">|</span>
                                    <a href="{{ route('invoices.pdf', $invoice) }}" class="text-indigo-700 hover:underline font-semibold">PDF</a>
                                    <span class="text-slate-300">|</span>
                                    <a href="{{ route('invoices.print', $invoice) }}" target="_blank" class="text-slate-600 hover:underline font-semibold">طباعة</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-slate-500">لا توجد فواتير مطابقة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-slate-200">{{ $invoices->links() }}</div>
    </div>
@endsection
