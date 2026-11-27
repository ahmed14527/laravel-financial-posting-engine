@props(['interpretation', 'title' => 'التفسير المحاسبي المكافئ (مدين / دائن)'])

<div class="bg-white rounded-xl border border-indigo-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 bg-indigo-50/70 border-b border-indigo-100 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="text-base font-bold text-indigo-950">{{ $title }}</h3>
            <p class="text-xs text-indigo-800 mt-0.5">
                مستند: <span class="font-mono font-semibold">{{ $interpretation['document_number'] }}</span>
                · مشتق مباشرة من حركات دفتر الأستاذ الفرعي المصنّف
            </p>
        </div>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-900 border border-amber-300">
            عرض إيضاحي للقراءة فقط — غير مُرحّل كدفتر أستاذ عام (GL)
        </span>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-slate-600">
                <tr>
                    <th class="px-5 py-3 text-right font-semibold">الحساب</th>
                    <th class="px-5 py-3 text-right font-semibold">مركز التكلفة</th>
                    <th class="px-5 py-3 text-left font-semibold">مدين (Debit)</th>
                    <th class="px-5 py-3 text-left font-semibold">دائن (Credit)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($interpretation['entries'] as $entry)
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-5 py-3">
                            <span class="font-mono font-semibold text-slate-900">{{ $entry['account_code'] }}</span>
                            <span class="text-slate-600">— {{ $entry['account_name_ar'] }}</span>
                            <span class="text-xs text-slate-400 block">{{ $entry['account_name_en'] }}</span>
                        </td>
                        <td class="px-5 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-mono bg-slate-100 text-slate-700">
                                {{ $entry['cost_center'] }}
                            </span>
                            @if ($entry['is_passthrough'])
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs bg-purple-100 text-purple-800 mr-1">
                                    مبلغ عابر
                                </span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-left font-semibold {{ $entry['debit_minor'] > 0 ? 'text-slate-900' : 'text-slate-400' }}">
                            @if ($entry['debit_minor'] > 0)
                                <span class="money">{{ \App\Support\Money::formatMinor($entry['debit_minor'], $interpretation['currency']) }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-5 py-3 text-left font-semibold {{ $entry['credit_minor'] > 0 ? 'text-slate-900' : 'text-slate-400' }}">
                            @if ($entry['credit_minor'] > 0)
                                <span class="money">{{ \App\Support\Money::formatMinor($entry['credit_minor'], $interpretation['currency']) }}</span>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="bg-slate-50 font-bold border-t border-slate-200">
                <tr>
                    <td colspan="2" class="px-5 py-3 text-right text-slate-700">
                        الإجمالي
                        @if ($interpretation['is_balanced'])
                            <span class="mr-2 inline-flex items-center px-2 py-0.5 rounded text-xs bg-emerald-100 text-emerald-800">متوازن</span>
                        @endif
                    </td>
                    <td class="px-5 py-3 text-left text-slate-900">
                        <span class="money">{{ \App\Support\Money::formatMinor($interpretation['total_debit_minor'], $interpretation['currency']) }}</span>
                    </td>
                    <td class="px-5 py-3 text-left text-slate-900">
                        <span class="money">{{ \App\Support\Money::formatMinor($interpretation['total_credit_minor'], $interpretation['currency']) }}</span>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="px-5 py-2.5 bg-slate-50 border-t border-slate-200 text-xs text-slate-500">
        ملاحظة معمارية: حساب <strong>1130 – الذمم المدينة</strong> يظهر هنا فقط كتمثيل محاسبي إيضاحي ولا يُخزّن كحركة تشغيلية في جدول <code class="font-mono">posting_lines</code>.
    </div>
</div>
