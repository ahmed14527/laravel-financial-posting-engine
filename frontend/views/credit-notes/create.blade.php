@extends('layouts.app')

@section('title', 'إنشاء إشعار دائن للفاتورة ' . $invoice->invoice_number)

@section('content')
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">إصدار إشعار دائن كامل</h1>
            <p class="text-sm text-slate-600 mt-1">
                مرتبط بالفاتورة المُصدرة <span class="font-mono font-bold">{{ $invoice->invoice_number }}</span> — العميل: {{ $invoice->customer->name }}
            </p>
        </div>
        <a href="{{ route('invoices.show', $invoice) }}" class="text-sm text-slate-600 hover:text-slate-900">← العودة للفاتورة</a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5">
            <h2 class="font-bold text-slate-900 mb-4">بيانات الإشعار الدائن</h2>
            <form method="POST" action="{{ route('credit-notes.store', $invoice) }}" class="space-y-4">
                @csrf
                <div>
                    <label for="reason" class="block text-sm font-medium text-slate-700 mb-1">سبب إصدار الإشعار الدائن *</label>
                    <textarea id="reason" name="reason" rows="4" required minlength="5"
                              placeholder="مثال: إلغاء الخدمة بالاتفاق قبل التسليم / تصحيح خطأ في الفوترة..."
                              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-rose-500 focus:outline-none">{{ old('reason') }}</textarea>
                </div>

                <div class="flex items-center gap-2">
                    <input type="checkbox" id="issue_now" name="issue_now" value="1" checked class="rounded border-slate-300 text-rose-600">
                    <label for="issue_now" class="text-sm text-slate-700">إصدار الإشعار الدائن وترحيل حركات العكس فوراً</label>
                </div>

                <div class="rounded-lg bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900">
                    <strong>ضمان سلامة السجل:</strong> لن يتم تعديل أو حذف الفاتورة الأصلية أو حركاتها المالية. سيُنشئ النظام دفعة ترحيل عكسية جديدة بمبالغ سالبة مرتبطة بمصدر <code class="font-mono">credit_note</code>.
                </div>

                <button type="submit" class="w-full px-5 py-2.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-sm font-bold transition">
                    تأكيد إنشاء الإشعار الدائن
                </button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 bg-slate-50">
                <h2 class="font-bold text-slate-900">معاينة حركات العكس المتوقعة في دفتر الأستاذ الفرعي</h2>
            </div>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-right font-semibold">الحساب</th>
                        <th class="px-4 py-3 text-left font-semibold">الحركة الأصلية</th>
                        <th class="px-4 py-3 text-left font-semibold">حركة العكس الجديدة</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($invoice->invoicePostingBatch?->lines ?? [] as $line)
                        <tr>
                            <td class="px-4 py-3">
                                <span class="font-mono font-bold">{{ $line->account_code }}</span> — {{ $line->account?->name_ar }}
                                <div class="text-xs text-slate-400 font-mono">{{ $line->cost_center }}</div>
                            </td>
                            <td class="px-4 py-3 text-left text-emerald-700 font-semibold">
                                <span class="money">{{ \App\Support\Money::formatMinor($line->amount_minor, $invoice->currency, true) }}</span>
                            </td>
                            <td class="px-4 py-3 text-left text-rose-700 font-bold">
                                <span class="money">{{ \App\Support\Money::formatMinor(-$line->amount_minor, $invoice->currency, true) }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-slate-50 font-bold border-t border-slate-200">
                    <tr>
                        <td class="px-4 py-3">الإجمالي</td>
                        <td class="px-4 py-3 text-left text-emerald-700"><span class="money">{{ \App\Support\Money::formatMinor($invoice->total_minor, $invoice->currency, true) }}</span></td>
                        <td class="px-4 py-3 text-left text-rose-700"><span class="money">{{ \App\Support\Money::formatMinor(-$invoice->total_minor, $invoice->currency, true) }}</span></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endsection
