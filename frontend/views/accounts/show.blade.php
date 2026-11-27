@extends('layouts.app')

@section('title', 'حركات الحساب ' . $account->code)

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">
                <span class="font-mono">{{ $account->code }}</span> — {{ $account->name_ar }}
            </h1>
            <p class="text-sm text-slate-600 mt-1">
                {{ $account->name_en }} · التصنيف: {{ $account->category->labelAr() }}
            </p>
        </div>
        <a href="{{ route('accounts.index') }}" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-semibold">
            ← دليل الحسابات
        </a>
    </div>

    @if ($account->code === '1130')
        <div class="mb-6 rounded-xl border border-indigo-200 bg-indigo-50 p-5 text-sm text-indigo-950">
            <strong>ملاحظة معمارية حول حساب 1130 (الذمم المدينة):</strong>
            هذا النظام يعمل بنمط <strong>دفتر الأستاذ الفرعي التشغيلي المصنّف (Categorized Operational Sub-Ledger)</strong> وليس دفتر أستاذ عام بقيد مزدوج.
            لذلك لا يتم تخزين حركات على حساب <code class="font-mono">1130</code> في جدول <code class="font-mono">posting_lines</code>، وإنما يُعرض كطرف مدين/دائن مكافئ في شاشة
            <a href="{{ route('accounting-interpretation.index') }}" class="underline font-bold">التفسير المحاسبي (مدين / دائن)</a>.
        </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold text-slate-500">صافي الحركات المُرحّلة على الحساب</p>
            <p class="text-2xl font-bold mt-2 {{ $netBalanceMinor < 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                <span class="money">{{ \App\Support\Money::formatMinor($netBalanceMinor, 'SAR') }}</span>
            </p>
        </div>
        <div class="md:col-span-2 bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
            <p class="text-xs font-semibold text-slate-500 mb-2">التوزيع حسب مراكز التكلفة</p>
            <div class="flex flex-wrap gap-3">
                @forelse ($byCostCenter as $cc)
                    <div class="px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 text-xs">
                        <span class="font-mono font-bold text-slate-800">{{ $cc->cost_center }}</span>
                        <span class="mx-1 text-slate-400">|</span>
                        <span class="money font-bold text-slate-900">{{ \App\Support\Money::formatMinor((int) $cc->total_minor, 'SAR') }}</span>
                        <span class="text-slate-500 mr-1">({{ $cc->count_lines }} حركة)</span>
                    </div>
                @empty
                    <span class="text-xs text-slate-500">لا توجد حركات مُرحّلة لهذا الحساب.</span>
                @endforelse
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="font-bold text-slate-900">تفاصيل الحركات المالية للحساب</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-right font-semibold">دفعة الترحيل</th>
                        <th class="px-4 py-3 text-right font-semibold">المستند المصدر</th>
                        <th class="px-4 py-3 text-right font-semibold">مركز التكلفة</th>
                        <th class="px-4 py-3 text-right font-semibold">الوصف</th>
                        <th class="px-4 py-3 text-left font-semibold">المبلغ</th>
                        <th class="px-4 py-3 text-right font-semibold">التوقيت</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($movements as $line)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-mono text-xs font-semibold">{{ $line->batch?->batch_number }}</td>
                            <td class="px-4 py-3 text-xs">
                                @if ($line->source_type === \App\Enums\PostingSourceType::Invoice)
                                    <a href="{{ route('invoices.show', $line->invoice_id) }}" class="text-emerald-700 hover:underline font-semibold">
                                        فاتورة {{ $line->invoice?->invoice_number }}
                                    </a>
                                @else
                                    <a href="{{ route('credit-notes.show', $line->source_id) }}" class="text-rose-700 hover:underline font-semibold">
                                        إشعار دائن #{{ $line->source_id }}
                                    </a>
                                    <span class="text-slate-400">({{ $line->invoice?->invoice_number }})</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">{{ $line->cost_center }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $line->description }}</td>
                            <td class="px-4 py-3 text-left font-bold {{ $line->amount_minor < 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                                <span class="money">{{ \App\Support\Money::formatMinor($line->amount_minor, 'SAR', true) }}</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ $line->created_at?->format('Y-m-d H:i:s') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">لا توجد حركات مُرحّلة على هذا الحساب.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-slate-200">{{ $movements->links() }}</div>
    </div>
@endsection
