@extends('layouts.app')

@section('title', 'فاتورة ' . $invoice->invoice_number)

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl font-bold font-mono text-slate-900">{{ $invoice->invoice_number }}</h1>
                <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $invoice->isIssued() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                    {{ $invoice->status->labelAr() }}
                </span>
                @if ($invoice->isCredited())
                    <span class="px-3 py-1 rounded-full text-xs font-semibold bg-rose-100 text-rose-800">
                        {{ $invoice->credit_status->labelAr() }}
                    </span>
                @endif
            </div>
            <p class="text-sm text-slate-600 mt-1">
                العميل: <strong>{{ $invoice->customer->name }}</strong> ({{ $invoice->customer->code }})
                @if ($invoice->issued_at)
                    · تاريخ الإصدار الفعلي: <span class="font-mono">{{ $invoice->issued_at->format('Y-m-d H:i') }}</span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('invoices.pdf', $invoice) }}" class="px-3.5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold transition">
                تحميل PDF
            </a>
            <a href="{{ route('invoices.print', $invoice) }}" target="_blank" class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold transition">
                طباعة
            </a>
            <a href="{{ route('invoices.csv', $invoice) }}" class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold transition">
                تصدير CSV
            </a>
            @if ($invoice->canBeCredited())
                <a href="{{ route('credit-notes.create', $invoice) }}" class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold transition">
                    إصدار إشعار دائن كامل
                </a>
            @endif
            <a href="{{ route('invoices.index') }}" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-semibold">
                ← جميع الفواتير
            </a>
        </div>
    </div>

    {{-- Issuance / Idempotency Action Card --}}
    @if ($invoice->isDraft())
        <div class="mb-6 bg-emerald-50 border border-emerald-200 rounded-xl p-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold text-emerald-950">إصدار الفاتورة وترحيلها مالياً</h2>
                    <p class="text-xs text-emerald-800 mt-1">
                        عند الإصدار: قفل الصف بـ <code class="font-mono">SELECT FOR UPDATE</code>، إعادة التحقق من الضريبة، إنشاء دفعة الترحيل في دفتر الأستاذ الفرعي، وتحديث الحالة داخل معاملة ذرية واحدة.
                    </p>
                </div>
                <form method="POST" action="{{ route('invoices.issue', $invoice) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div>
                        <label for="idempotency_key" class="block text-[11px] font-semibold text-emerald-900 mb-1">مفتاح عدم التكرار (Idempotency-Key)</label>
                        <input type="text" id="idempotency_key" name="idempotency_key" value="{{ $suggestedIdempotencyKey }}"
                               class="w-72 rounded-lg border border-emerald-300 bg-white px-2.5 py-2 text-xs font-mono text-slate-700">
                    </div>
                    <button type="submit" class="px-5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold transition">
                        إصدار الفاتورة الآن
                    </button>
                </form>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        {{-- Lines Table --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200">
                <h2 class="font-bold text-slate-900">بنود الفاتورة</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-4 py-3 text-right font-semibold">الوصف</th>
                            <th class="px-4 py-3 text-right font-semibold">الحساب / المركز</th>
                            <th class="px-4 py-3 text-right font-semibold">الضريبة</th>
                            <th class="px-4 py-3 text-left font-semibold">الصافي</th>
                            <th class="px-4 py-3 text-left font-semibold">قيمة الضريبة</th>
                            <th class="px-4 py-3 text-left font-semibold">الإجمالي</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($invoice->lines as $line)
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $line->description }}</div>
                                    <div class="text-xs text-slate-500">
                                        الكمية: {{ $line->quantity }} × <span class="money">{{ \App\Support\Money::formatMinor($line->unit_price_minor, $invoice->currency) }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <a href="{{ route('accounts.show', $line->account_code) }}" class="font-mono font-bold text-slate-800 hover:text-emerald-700">
                                        {{ $line->account_code }}
                                    </a>
                                    <span class="text-slate-600">{{ $line->account?->name_ar }}</span>
                                    <div class="mt-0.5">
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono">{{ $line->cost_center }}</span>
                                        @if ($line->is_passthrough)
                                            <span class="px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 mr-1">مبلغ عابر</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <div>{{ $line->tax_treatment->labelAr() }}</div>
                                    <div class="text-slate-400 font-mono">{{ \App\Support\Money::formatBpsAsPercent($line->vat_rate_bps) }}</div>
                                </td>
                                <td class="px-4 py-3 text-left"><span class="money">{{ \App\Support\Money::formatMinor($line->net_amount_minor, $invoice->currency) }}</span></td>
                                <td class="px-4 py-3 text-left"><span class="money">{{ \App\Support\Money::formatMinor($line->vat_amount_minor, $invoice->currency) }}</span></td>
                                <td class="px-4 py-3 text-left font-semibold"><span class="money">{{ \App\Support\Money::formatMinor($line->gross_amount_minor, $invoice->currency) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Totals Summary --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-3 h-fit">
            <h2 class="font-bold text-slate-900 border-b border-slate-100 pb-3">ملخص الفاتورة</h2>
            <div class="flex justify-between text-sm">
                <span class="text-slate-600">الإجمالي قبل الضريبة</span>
                <span class="money font-semibold">{{ \App\Support\Money::formatMinor($invoice->subtotal_minor, $invoice->currency) }}</span>
            </div>
            <div class="flex justify-between text-sm">
                <span class="text-slate-600">ضريبة القيمة المضافة</span>
                <span class="money font-semibold">{{ \App\Support\Money::formatMinor($invoice->vat_total_minor, $invoice->currency) }}</span>
            </div>
            <div class="flex justify-between text-base font-bold border-t border-slate-200 pt-3 text-slate-900">
                <span>الإجمالي النهائي</span>
                <span class="money text-emerald-700">{{ \App\Support\Money::formatMinor($invoice->total_minor, $invoice->currency) }}</span>
            </div>
            @if ($invoice->notes)
                <div class="pt-3 border-t border-slate-100 text-xs text-slate-600">
                    <strong>ملاحظات:</strong> {{ $invoice->notes }}
                </div>
            @endif
        </div>
    </div>

    {{-- Persisted Sub-Ledger Posting Batches --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mb-6">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <div>
                <h2 class="font-bold text-slate-900">حركات دفتر الأستاذ الفرعي المُرحّلة (Persisted Sub-Ledger)</h2>
                <p class="text-xs text-slate-500">سجل تاريخي غير قابل للتعديل أو الحذف — يشمل الترحيل الأصلي وأي عكوسات إشعارات دائنة.</p>
            </div>
        </div>

        @forelse ($invoice->postingBatches as $batch)
            <div class="border-b border-slate-200 last:border-b-0">
                <div class="px-5 py-3 bg-slate-50 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2">
                        <span class="font-mono font-bold text-slate-900">{{ $batch->batch_number }}</span>
                        <span class="px-2 py-0.5 rounded font-semibold {{ $batch->source_type === \App\Enums\PostingSourceType::Invoice ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                            {{ $batch->source_type->labelAr() }} (#{{ $batch->source_id }})
                        </span>
                    </div>
                    <span class="text-slate-500 font-mono">تاريخ الترحيل: {{ $batch->posted_at->format('Y-m-d H:i:s') }}</span>
                </div>
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($batch->lines as $pLine)
                            <tr>
                                <td class="px-5 py-2.5">
                                    <a href="{{ route('accounts.show', $pLine->account_code) }}" class="font-mono font-bold text-slate-900 hover:text-emerald-700">
                                        {{ $pLine->account_code }}
                                    </a>
                                    <span class="text-slate-600">— {{ $pLine->account?->name_ar }}</span>
                                    @if ($pLine->is_passthrough)
                                        <span class="mr-1 px-1.5 py-0.5 rounded text-[11px] bg-purple-100 text-purple-800">مستبعد من الإيرادات (عابر)</span>
                                    @endif
                                </td>
                                <td class="px-5 py-2.5 text-xs font-mono text-slate-600">{{ $pLine->cost_center }}</td>
                                <td class="px-5 py-2.5 text-xs text-slate-500">{{ $pLine->description }}</td>
                                <td class="px-5 py-2.5 text-left font-bold {{ $pLine->amount_minor < 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                                    <span class="money">{{ \App\Support\Money::formatMinor($pLine->amount_minor, $invoice->currency, true) }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @empty
            <div class="px-5 py-6 text-center text-sm text-slate-500">
                لم يتم ترحيل حركات مالية بعد لأن الفاتورة ما زالت في حالة مسودة.
            </div>
        @endforelse
    </div>

    {{-- Illustrative Read-Only Accounting Interpretation --}}
    <div class="mb-6">
        <x-accounting-interpretation :interpretation="$interpretation" title="التفسير المحاسبي للفاتورة (مدين / دائن)" />
    </div>

    {{-- Linked Credit Notes & Audit Logs --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200">
                <h2 class="font-bold text-slate-900">الإشعارات الدائنة المرتبطة</h2>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($invoice->creditNotes as $cn)
                    <a href="{{ route('credit-notes.show', $cn) }}" class="flex items-center justify-between px-5 py-3 hover:bg-slate-50">
                        <div>
                            <span class="font-mono font-bold text-slate-900">{{ $cn->credit_note_number }}</span>
                            <span class="mr-2 px-2 py-0.5 rounded text-xs {{ $cn->isIssued() ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                {{ $cn->status->labelAr() }}
                            </span>
                            <p class="text-xs text-slate-500 mt-1">{{ $cn->reason }}</p>
                        </div>
                        <span class="money text-sm font-bold text-rose-700">{{ \App\Support\Money::formatMinor(-$cn->total_minor, $cn->currency) }}</span>
                    </a>
                @empty
                    <div class="px-5 py-6 text-center text-sm text-slate-500">لا توجد إشعارات دائنة مرتبطة بهذه الفاتورة.</div>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200">
                <h2 class="font-bold text-slate-900">سجل التدقيق المرتبط</h2>
            </div>
            <div class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                @forelse ($auditLogs as $log)
                    <div class="px-5 py-3 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-800">{{ $log->event_type->labelAr() }}</span>
                            <span class="font-mono text-slate-400">{{ $log->occurred_at->format('Y-m-d H:i:s') }}</span>
                        </div>
                        <div class="text-slate-500 font-mono mt-1 break-all">
                            {{ json_encode($log->metadata, JSON_UNESCAPED_UNICODE) }}
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-6 text-center text-sm text-slate-500">لا توجد أحداث تدقيق.</div>
                @endforelse
            </div>
        </div>
    </div>
@endsection
