@extends('layouts.app')

@section('title', 'سجل الترحيل المالي')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">سجل الترحيل المالي (Posting History)</h1>
            <p class="text-sm text-slate-600 mt-1">
                جميع دفعات وحركات دفتر الأستاذ الفرعي التشغيلي المصنّف. محمي بعمود مولّد وفهرس فريد مركّب في MySQL 8.0 ضد التكرار مع Triggers تمنع التعديل أو الحذف.
            </p>
        </div>
        <a href="{{ route('postings.export.csv', array_filter($filters, fn ($v) => $v !== '')) }}" class="px-4 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-sm font-semibold transition">
            تصدير الحركات CSV
        </a>
    </div>

    <form method="GET" action="{{ route('postings.index') }}" class="bg-white rounded-xl border border-slate-200 shadow-sm p-4 mb-6 grid grid-cols-1 md:grid-cols-5 gap-3 text-sm">
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">نوع المصدر</label>
            <select name="source_type" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs">
                <option value="">الكل</option>
                <option value="invoice" @selected($filters['source_type'] === 'invoice')>فاتورة (invoice)</option>
                <option value="credit_note" @selected($filters['source_type'] === 'credit_note')>إشعار دائن (credit_note)</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">الحساب</label>
            <select name="account_code" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs">
                <option value="">الكل</option>
                @foreach ($accounts as $acc)
                    <option value="{{ $acc->code }}" @selected($filters['account_code'] === $acc->code)>{{ $acc->code }} — {{ $acc->name_ar }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">مركز التكلفة</label>
            <select name="cost_center" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs">
                <option value="">الكل</option>
                @foreach ($costCenters as $code => $label)
                    <option value="{{ $code }}" @selected($filters['cost_center'] === $code)>{{ $code }} - {{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">تصنيف المبلغ العابر</label>
            <select name="passthrough" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs">
                <option value="">الكل</option>
                <option value="0" @selected($filters['passthrough'] === '0')>تشغيلي فقط (غير عابر)</option>
                <option value="1" @selected($filters['passthrough'] === '1')>مبالغ عابرة فقط (مستحقات ملاك)</option>
            </select>
        </div>
        <div class="flex items-end gap-2">
            <button type="submit" class="flex-1 px-4 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold">تصفية</button>
            <a href="{{ route('postings.index') }}" class="px-3 py-2 rounded-lg border border-slate-300 text-xs text-slate-600">إعادة ضبط</a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mb-6">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="font-bold text-slate-900">حركات دفتر الأستاذ الفرعي ({{ $movements->total() }})</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-right font-semibold">الدفعة</th>
                        <th class="px-4 py-3 text-right font-semibold">المصدر والمستند</th>
                        <th class="px-4 py-3 text-right font-semibold">الحساب</th>
                        <th class="px-4 py-3 text-right font-semibold">مركز التكلفة</th>
                        <th class="px-4 py-3 text-left font-semibold">المبلغ</th>
                        <th class="px-4 py-3 text-right font-semibold">وقت الترحيل</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($movements as $line)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-800">{{ $line->batch?->batch_number }}</td>
                            <td class="px-4 py-3 text-xs">
                                @if ($line->source_type === \App\Enums\PostingSourceType::Invoice)
                                    <a href="{{ route('invoices.show', $line->invoice_id) }}" class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold hover:underline">
                                        فاتورة {{ $line->invoice?->invoice_number }}
                                    </a>
                                @else
                                    <a href="{{ route('credit-notes.show', $line->source_id) }}" class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-semibold hover:underline">
                                        إشعار دائن #{{ $line->source_id }}
                                    </a>
                                    <span class="text-slate-400 mr-1">(فاتورة {{ $line->invoice?->invoice_number }})</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <a href="{{ route('accounts.show', $line->account_code) }}" class="font-mono font-bold text-slate-900 hover:text-emerald-700">{{ $line->account_code }}</a>
                                <span class="text-slate-600">— {{ $line->account?->name_ar }}</span>
                                @if ($line->is_passthrough)
                                    <span class="mr-1 px-1.5 py-0.5 rounded text-[11px] bg-purple-100 text-purple-800">عابر</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-700">{{ $line->cost_center }}</td>
                            <td class="px-4 py-3 text-left font-bold {{ $line->amount_minor < 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                                <span class="money">{{ \App\Support\Money::formatMinor($line->amount_minor, 'SAR', true) }}</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ $line->created_at?->format('Y-m-d H:i:s') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">لا توجد حركات مطابقة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-slate-200">{{ $movements->links() }}</div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="font-bold text-slate-900">دفعات الترحيل (Posting Batches)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-right font-semibold">رقم الدفعة</th>
                        <th class="px-4 py-3 text-right font-semibold">المصدر</th>
                        <th class="px-4 py-3 text-right font-semibold">الفاتورة المرتبطة</th>
                        <th class="px-4 py-3 text-center font-semibold">عدد السطور</th>
                        <th class="px-4 py-3 text-left font-semibold">صافي الدفعة</th>
                        <th class="px-4 py-3 text-right font-semibold">تاريخ الترحيل</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($batches as $batch)
                        <tr>
                            <td class="px-4 py-3 font-mono font-bold text-slate-900">{{ $batch->batch_number }}</td>
                            <td class="px-4 py-3 text-xs font-mono">{{ $batch->source_type->value }} #{{ $batch->source_id }}</td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <a href="{{ route('invoices.show', $batch->invoice_id) }}" class="text-emerald-700 hover:underline">{{ $batch->invoice?->invoice_number }}</a>
                            </td>
                            <td class="px-4 py-3 text-center">{{ $batch->lines->count() }}</td>
                            <td class="px-4 py-3 text-left font-bold {{ $batch->totalAmountMinor() < 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                                <span class="money">{{ \App\Support\Money::formatMinor($batch->totalAmountMinor(), 'SAR', true) }}</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ $batch->posted_at->format('Y-m-d H:i:s') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-slate-200">{{ $batches->links() }}</div>
    </div>
@endsection
