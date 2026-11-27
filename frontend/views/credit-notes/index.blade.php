@extends('layouts.app')

@section('title', 'الإشعارات الدائنة')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">الإشعارات الدائنة (Credit Notes)</h1>
            <p class="text-sm text-slate-600 mt-1">
                كل إشعار دائن مرتبط بفاتورة مُصدرة ويعكس أثرها المالي بحركات سالبة جديدة دون تعديل أو حذف التاريخ المالي الأصلي.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('credit-notes.export.csv') }}" class="px-4 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-sm font-semibold transition">
                تصدير CSV
            </a>
            <a href="{{ route('invoices.index', ['status' => 'issued']) }}" class="px-4 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold">
                اختر فاتورة مُصدرة لإصدار إشعار دائن
            </a>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-right font-semibold">رقم الإشعار الدائن</th>
                        <th class="px-4 py-3 text-right font-semibold">الفاتورة الأصلية</th>
                        <th class="px-4 py-3 text-right font-semibold">العميل</th>
                        <th class="px-4 py-3 text-right font-semibold">الحالة</th>
                        <th class="px-4 py-3 text-right font-semibold">السبب</th>
                        <th class="px-4 py-3 text-left font-semibold">الإجمالي المعكوس</th>
                        <th class="px-4 py-3 text-center font-semibold">إجراء</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($creditNotes as $cn)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono font-bold text-slate-900">
                                <a href="{{ route('credit-notes.show', $cn) }}" class="hover:text-emerald-700">{{ $cn->credit_note_number }}</a>
                                @if ($cn->postingBatch)
                                    <div class="text-[11px] text-slate-400 font-normal">{{ $cn->postingBatch->batch_number }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <a href="{{ route('invoices.show', $cn->invoice) }}" class="text-emerald-700 hover:underline font-semibold">
                                    {{ $cn->invoice->invoice_number }}
                                </a>
                            </td>
                            <td class="px-4 py-3 text-slate-800">{{ $cn->customer->name }}</td>
                            <td class="px-4 py-3">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $cn->isIssued() ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $cn->status->labelAr() }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 max-w-xs truncate">{{ $cn->reason }}</td>
                            <td class="px-4 py-3 text-left font-bold text-rose-700">
                                <span class="money">{{ \App\Support\Money::formatMinor(-$cn->total_minor, $cn->currency) }}</span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <div class="inline-flex items-center gap-2 text-xs">
                                    <a href="{{ route('credit-notes.show', $cn) }}" class="text-emerald-700 hover:underline font-semibold">التفاصيل</a>
                                    <span class="text-slate-300">|</span>
                                    <a href="{{ route('credit-notes.pdf', $cn) }}" class="text-indigo-700 hover:underline font-semibold">PDF</a>
                                    <span class="text-slate-300">|</span>
                                    <a href="{{ route('credit-notes.print', $cn) }}" target="_blank" class="text-slate-600 hover:underline font-semibold">طباعة</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500">لا توجد إشعارات دائنة بعد.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-slate-200">{{ $creditNotes->links() }}</div>
    </div>
@endsection
