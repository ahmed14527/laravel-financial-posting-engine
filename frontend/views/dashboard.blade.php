@extends('layouts.app')

@section('title', 'لوحة التحكم المالية')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">لوحة التحكم المالية</h1>
            <p class="text-sm text-slate-600 mt-1">
                ملخص فوري لحركات دفتر الأستاذ الفرعي التشغيلي المصنّف (Sub-Ledger) مع استبعاد مستحقات الملاك العابرة من صافي الإيرادات.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('invoices.create') }}" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition">
                + إنشاء فاتورة جديدة
            </a>
            <a href="{{ route('customers.index') }}" class="px-4 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-sm font-semibold transition">
                إدارة العملاء
            </a>
        </div>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold text-slate-500">إجمالي الفواتير المُصدرة</p>
            <p class="text-xl font-bold text-slate-900 mt-2">
                <span class="money">{{ \App\Support\Money::formatMinor($summary['issued_invoices_total_minor'], $summary['currency']) }}</span>
            </p>
            <p class="text-xs text-slate-500 mt-1">
                {{ $summary['issued_invoices_count'] }} فاتورة مُصدرة · {{ $summary['draft_invoices_count'] }} مسودة
            </p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold text-slate-500">إجمالي الإشعارات الدائنة المُصدرة</p>
            <p class="text-xl font-bold text-rose-700 mt-2">
                <span class="money">{{ \App\Support\Money::formatMinor($summary['issued_credit_notes_total_minor'], $summary['currency']) }}</span>
            </p>
            <p class="text-xs text-slate-500 mt-1">
                {{ $summary['issued_credit_notes_count'] }} إشعار دائن مُصدر
            </p>
        </div>

        <div class="bg-white rounded-xl border border-emerald-200 bg-emerald-50/30 p-4 shadow-sm">
            <p class="text-xs font-semibold text-emerald-800">صافي الإيرادات (بدون المبالغ العابرة)</p>
            <p class="text-xl font-bold text-emerald-700 mt-2">
                <span class="money">{{ \App\Support\Money::formatMinor($summary['net_revenue_minor'], $summary['currency']) }}</span>
            </p>
            <p class="text-xs text-emerald-700/80 mt-1">
                حسابات الإيرادات (4210 / 4320 / 4420)
            </p>
        </div>

        <div class="bg-white rounded-xl border border-amber-200 bg-amber-50/30 p-4 shadow-sm">
            <p class="text-xs font-semibold text-amber-800">ضريبة القيمة المضافة المستحقة (2170)</p>
            <p class="text-xl font-bold text-amber-700 mt-2">
                <span class="money">{{ \App\Support\Money::formatMinor($summary['output_vat_minor'], $summary['currency']) }}</span>
            </p>
            <p class="text-xs text-amber-700/80 mt-1">
                صافي Output VAT بعد العكوسات
            </p>
        </div>

        <div class="bg-white rounded-xl border border-purple-200 bg-purple-50/30 p-4 shadow-sm">
            <p class="text-xs font-semibold text-purple-800">مستحقات الملاك المستبعدة (2190)</p>
            <p class="text-xl font-bold text-purple-700 mt-2">
                <span class="money">{{ \App\Support\Money::formatMinor($summary['owner_payables_minor'], $summary['currency']) }}</span>
            </p>
            <p class="text-xs text-purple-700/80 mt-1">
                بنود <code class="font-mono">is_passthrough = true</code>
            </p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Account Summary --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="font-bold text-slate-900">ملخص دليل الحسابات</h2>
                <a href="{{ route('accounts.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">عرض الكل</a>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach ($summary['account_summaries'] as $row)
                    @php($acc = $row['account'])
                    <a href="{{ route('accounts.show', $acc->code) }}" class="flex items-center justify-between px-5 py-3 hover:bg-slate-50 transition">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-bold text-slate-900 text-sm">{{ $acc->code }}</span>
                                <span class="text-sm font-medium text-slate-800">{{ $acc->name_ar }}</span>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">
                                {{ $acc->category->labelAr() }}
                                @if ($acc->code === '1130')
                                    · <span class="text-indigo-600">للتفسير المحاسبي فقط</span>
                                @elseif ($acc->is_passthrough_default)
                                    · <span class="text-purple-700">مبلغ عابر</span>
                                @else
                                    · {{ $row['movement_count'] }} حركة
                                @endif
                            </p>
                        </div>
                        <div class="text-left">
                            <span class="money text-sm font-bold {{ $row['net_minor'] < 0 ? 'text-rose-700' : 'text-slate-900' }}">
                                {{ \App\Support\Money::formatMinor($row['net_minor'], $summary['currency']) }}
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Recent Movements --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h2 class="font-bold text-slate-900">أحدث الحركات المالية المُرحّلة</h2>
                    <p class="text-xs text-slate-500">كل حركة مرتبطة بدفعة ترحيل ومستند مصدر غير قابل للتعديل</p>
                </div>
                <a href="{{ route('postings.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">سجل الترحيل الكامل</a>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-4 py-3 text-right font-semibold">الحساب</th>
                            <th class="px-4 py-3 text-right font-semibold">المصدر</th>
                            <th class="px-4 py-3 text-right font-semibold">مركز التكلفة</th>
                            <th class="px-4 py-3 text-left font-semibold">المبلغ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($summary['recent_movements'] as $movement)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3">
                                    <a href="{{ route('accounts.show', $movement->account_code) }}" class="font-semibold text-slate-900 hover:text-emerald-700">
                                        <span class="font-mono">{{ $movement->account_code }}</span> — {{ $movement->account?->name_ar }}
                                    </a>
                                    @if ($movement->is_passthrough)
                                        <span class="mr-1 px-1.5 py-0.5 rounded text-[11px] bg-purple-100 text-purple-800">عابر</span>
                                    @endif
                                    <div class="text-xs text-slate-500">{{ $movement->description }}</div>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    @if ($movement->source_type === \App\Enums\PostingSourceType::Invoice)
                                        <a href="{{ route('invoices.show', $movement->invoice_id) }}" class="inline-flex items-center px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold hover:underline">
                                            فاتورة {{ $movement->invoice?->invoice_number }}
                                        </a>
                                    @else
                                        <a href="{{ route('credit-notes.show', $movement->source_id) }}" class="inline-flex items-center px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-semibold hover:underline">
                                            إشعار دائن #{{ $movement->source_id }}
                                        </a>
                                    @endif
                                    <div class="text-slate-400 font-mono mt-0.5">{{ $movement->batch?->batch_number }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded text-xs font-mono bg-slate-100 text-slate-700">{{ $movement->cost_center }}</span>
                                </td>
                                <td class="px-4 py-3 text-left font-bold {{ $movement->amount_minor < 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                                    <span class="money">{{ \App\Support\Money::formatMinor($movement->amount_minor, $summary['currency'], true) }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-slate-500">لا توجد حركات مالية مُرحّلة بعد.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
