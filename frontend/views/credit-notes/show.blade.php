@extends('layouts.app')

@section('title', 'إشعار دائن ' . $creditNote->credit_note_number)

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl font-bold font-mono text-slate-900">{{ $creditNote->credit_note_number }}</h1>
                <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $creditNote->isIssued() ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                    {{ $creditNote->status->labelAr() }}
                </span>
            </div>
            <p class="text-sm text-slate-600 mt-1">
                مرجع الفاتورة الأصلية:
                <a href="{{ route('invoices.show', $creditNote->invoice) }}" class="font-mono font-bold text-emerald-700 hover:underline">
                    {{ $creditNote->invoice->invoice_number }}
                </a>
                · العميل: <strong>{{ $creditNote->customer->name }}</strong>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('credit-notes.pdf', $creditNote) }}" class="px-3.5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold transition">
                تحميل PDF
            </a>
            <a href="{{ route('credit-notes.print', $creditNote) }}" target="_blank" class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold transition">
                طباعة
            </a>
            @if ($creditNote->isDraft())
                <form method="POST" action="{{ route('credit-notes.issue', $creditNote) }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-sm font-bold transition">
                        إصدار الإشعار الدائن الآن
                    </button>
                </form>
            @endif
            <a href="{{ route('credit-notes.index') }}" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-semibold">
                ← الإشعارات الدائنة
            </a>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 mb-6 grid grid-cols-1 md:grid-cols-4 gap-4 text-sm">
        <div class="md:col-span-2">
            <p class="text-xs font-semibold text-slate-500">سبب الإشعار الدائن</p>
            <p class="text-slate-900 mt-1">{{ $creditNote->reason }}</p>
        </div>
        <div>
            <p class="text-xs font-semibold text-slate-500">الصافي / الضريبة</p>
            <p class="mt-1"><span class="money font-semibold">{{ \App\Support\Money::formatMinor(-$creditNote->subtotal_minor, $creditNote->currency) }}</span></p>
            <p class="text-xs text-slate-500">الضريبة: <span class="money">{{ \App\Support\Money::formatMinor(-$creditNote->vat_total_minor, $creditNote->currency) }}</span></p>
        </div>
        <div>
            <p class="text-xs font-semibold text-slate-500">الإجمالي المعكوس</p>
            <p class="text-lg font-bold text-rose-700 mt-1"><span class="money">{{ \App\Support\Money::formatMinor(-$creditNote->total_minor, $creditNote->currency) }}</span></p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        {{-- Reversal Movements --}}
        <div class="bg-white rounded-xl border border-rose-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 bg-rose-50/70 border-b border-rose-200">
                <h2 class="font-bold text-rose-950">حركات العكس المسجلة للإشعار الدائن</h2>
                @if ($creditNote->postingBatch)
                    <p class="text-xs text-rose-800 font-mono mt-0.5">
                        الدفعة: {{ $creditNote->postingBatch->batch_number }} · source_type=credit_note · source_id={{ $creditNote->id }}
                    </p>
                @endif
            </div>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <tbody class="divide-y divide-slate-100">
                    @forelse ($creditNote->postingBatch?->lines ?? [] as $line)
                        <tr>
                            <td class="px-4 py-3">
                                <a href="{{ route('accounts.show', $line->account_code) }}" class="font-mono font-bold hover:text-emerald-700">{{ $line->account_code }}</a>
                                — {{ $line->account?->name_ar }}
                                <div class="text-xs text-slate-400 font-mono">{{ $line->cost_center }}</div>
                            </td>
                            <td class="px-4 py-3 text-left font-bold text-rose-700">
                                <span class="money">{{ \App\Support\Money::formatMinor($line->amount_minor, $creditNote->currency, true) }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="px-4 py-6 text-center text-slate-500">لم تُرحّل حركات العكس بعد (حالة مسودة).</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Preserved Original Invoice Movements --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 bg-slate-50 border-b border-slate-200">
                <h2 class="font-bold text-slate-900">الحركات الأصلية المحفوظة للفاتورة (دون أي تعديل)</h2>
                @if ($creditNote->invoice->invoicePostingBatch)
                    <p class="text-xs text-slate-500 font-mono mt-0.5">
                        الدفعة: {{ $creditNote->invoice->invoicePostingBatch->batch_number }} · source_type=invoice · source_id={{ $creditNote->invoice_id }}
                    </p>
                @endif
            </div>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <tbody class="divide-y divide-slate-100">
                    @foreach ($creditNote->invoice->invoicePostingBatch?->lines ?? [] as $line)
                        <tr>
                            <td class="px-4 py-3">
                                <a href="{{ route('accounts.show', $line->account_code) }}" class="font-mono font-bold hover:text-emerald-700">{{ $line->account_code }}</a>
                                — {{ $line->account?->name_ar }}
                                <div class="text-xs text-slate-400 font-mono">{{ $line->cost_center }}</div>
                            </td>
                            <td class="px-4 py-3 text-left font-bold text-emerald-700">
                                <span class="money">{{ \App\Support\Money::formatMinor($line->amount_minor, $creditNote->currency, true) }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="mb-6">
        <x-accounting-interpretation :interpretation="$interpretation" title="التفسير المحاسبي للإشعار الدائن (مدين / دائن)" />
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200">
            <h2 class="font-bold text-slate-900">سجل التدقيق المرتبط بالإشعار الدائن</h2>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse ($auditLogs as $log)
                <div class="px-5 py-3 text-xs flex flex-wrap justify-between gap-2">
                    <div>
                        <span class="font-semibold text-slate-800">{{ $log->event_type->labelAr() }}</span>
                        <span class="text-slate-500 font-mono mr-2">{{ json_encode($log->metadata, JSON_UNESCAPED_UNICODE) }}</span>
                    </div>
                    <span class="font-mono text-slate-400">{{ $log->occurred_at->format('Y-m-d H:i:s') }}</span>
                </div>
            @empty
                <div class="px-5 py-6 text-center text-sm text-slate-500">لا توجد أحداث تدقيق.</div>
            @endforelse
        </div>
    </div>
@endsection
