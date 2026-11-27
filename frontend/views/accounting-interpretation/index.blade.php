@extends('layouts.app')

@section('title', 'التفسير المحاسبي (مدين / دائن)')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-slate-900">التفسير المحاسبي — عرض مدين / دائن (قراءة فقط)</h1>
        <p class="text-sm text-slate-600 mt-1">
            توضيح كيف تُقابل حركات دفتر الأستاذ الفرعي المصنّف (Sub-Ledger) قيود القيد المزدوج التقليدية عند الحاجة للتصدير أو العرض المحاسبي.
        </p>
    </div>

    <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
        <strong>تنويه معماري مهم:</strong>
        القيود المعروضة في هذه الصفحة هي <strong>تمثيل محاسبي إيضاحي للقراءة فقط</strong> مشتق ديناميكياً من المستندات وحركات <code class="font-mono">posting_lines</code>،
        وليست قيود يومية مُخزّنة في دفتر أستاذ عام بقيد مزدوج (Double-Entry GL).
    </div>

    <div class="space-y-8">
        <section class="space-y-4">
            <h2 class="text-lg font-bold text-slate-900">الفواتير المُصدرة</h2>
            @forelse ($invoiceInterpretations as $item)
                <x-accounting-interpretation
                    :interpretation="$item['interpretation']"
                    :title="'فاتورة ' . $item['invoice']->invoice_number . ' — ' . $item['invoice']->customer->name"
                />
            @empty
                <div class="bg-white rounded-xl border border-slate-200 p-6 text-center text-sm text-slate-500">لا توجد فواتير مُصدرة بعد.</div>
            @endforelse
        </section>

        <section class="space-y-4">
            <h2 class="text-lg font-bold text-slate-900">الإشعارات الدائنة المُصدرة</h2>
            @forelse ($creditNoteInterpretations as $item)
                <x-accounting-interpretation
                    :interpretation="$item['interpretation']"
                    :title="'إشعار دائن ' . $item['credit_note']->credit_note_number . ' (عكس فاتورة ' . $item['credit_note']->invoice->invoice_number . ')'"
                />
            @empty
                <div class="bg-white rounded-xl border border-slate-200 p-6 text-center text-sm text-slate-500">لا توجد إشعارات دائنة مُصدرة بعد.</div>
            @endforelse
        </section>
    </div>
@endsection
