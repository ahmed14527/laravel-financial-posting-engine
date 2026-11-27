<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: xbriyaz, dejavusans, sans-serif;
            color: #0f172a;
            font-size: 10pt;
            line-height: 1.5;
            direction: rtl;
        }
        .header-box {
            border-bottom: 2px solid #9f1239;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .title {
            font-size: 17pt;
            font-weight: bold;
            color: #9f1239;
            margin: 0;
        }
        .subtitle {
            font-size: 9pt;
            color: #475569;
            margin-top: 2px;
        }
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 4px;
            font-size: 9pt;
            font-weight: bold;
        }
        .badge-issued { background-color: #ffe4e6; color: #9f1239; }
        .badge-draft { background-color: #fef3c7; color: #92400e; }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .meta-card {
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            padding: 10px;
            vertical-align: top;
            width: 50%;
        }
        .reason-box {
            border: 1px solid #fecdd3;
            background-color: #fff1f2;
            padding: 9px 12px;
            margin-bottom: 14px;
            font-size: 9.5pt;
        }
        .section-heading {
            font-size: 11pt;
            font-weight: bold;
            color: #0f172a;
            margin: 14px 0 6px 0;
            padding-bottom: 3px;
            border-bottom: 1px solid #cbd5e1;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 9pt;
        }
        table.data-table th {
            background-color: #0f172a;
            color: #ffffff;
            padding: 6px 7px;
            text-align: right;
            font-weight: bold;
        }
        table.data-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 6px 7px;
            vertical-align: top;
        }
        .num {
            text-align: left;
            direction: ltr;
            white-space: nowrap;
        }
        .totals-wrap {
            width: 48%;
            margin-right: auto;
            border: 1px solid #fecdd3;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .totals-wrap td {
            padding: 6px 10px;
            border-bottom: 1px solid #ffe4e6;
        }
        .totals-grand td {
            background-color: #fff1f2;
            color: #9f1239;
            font-weight: bold;
            font-size: 10.5pt;
            border-top: 2px solid #e11d48;
            border-bottom: none;
        }
        .notice-box {
            border: 1px solid #fcd34d;
            background-color: #fffbeb;
            color: #78350f;
            padding: 7px 10px;
            font-size: 8.5pt;
            margin-top: 6px;
        }
        .negative { color: #be123c; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header-box">
        <table width="100%">
            <tr>
                <td style="text-align: right; vertical-align: top;">
                    <div class="title">إشعار دائن كامل (Credit Note)</div>
                    <div class="subtitle">عكس مالي غير قابل للتعديل دون المساس بالسجل التاريخي للفاتورة الأصلية</div>
                </td>
                <td style="text-align: left; vertical-align: top;">
                    <div style="font-size: 13pt; font-weight: bold; direction: ltr;">{{ $creditNote->credit_note_number }}</div>
                    <div style="margin-top: 4px;">
                        <span class="badge {{ $creditNote->isIssued() ? 'badge-issued' : 'badge-draft' }}">
                            {{ $creditNote->status->labelAr() }}
                        </span>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-card">
                <div style="font-weight: bold; margin-bottom: 4px;">بيانات العميل</div>
                <div><strong>الاسم:</strong> {{ $creditNote->customer->name }}</div>
                <div><strong>رمز العميل:</strong> <span style="direction: ltr;">{{ $creditNote->customer->code }}</span></div>
                @if ($creditNote->customer->vat_number)
                    <div><strong>الرقم الضريبي:</strong> <span style="direction: ltr;">{{ $creditNote->customer->vat_number }}</span></div>
                @endif
            </td>
            <td class="meta-card">
                <div style="font-weight: bold; margin-bottom: 4px;">المرجع والتواريخ</div>
                <div><strong>الفاتورة الأصلية:</strong> <span style="direction: ltr;">{{ $creditNote->invoice->invoice_number }}</span></div>
                <div><strong>تاريخ الإصدار:</strong> {{ $creditNote->issued_at?->format('Y-m-d H:i') ?? 'مسودة' }}</div>
                <div><strong>دفعة العكس:</strong> {{ $creditNote->postingBatch?->batch_number ?? '—' }}</div>
                <div><strong>العملة:</strong> {{ $creditNote->currency }}</div>
            </td>
        </tr>
    </table>

    <div class="reason-box">
        <strong>سبب إصدار الإشعار الدائن:</strong> {{ $creditNote->reason }}
    </div>

    <div class="section-heading">حركات العكس المُرحّلة في دفتر الأستاذ الفرعي</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>الحساب</th>
                <th>مركز التكلفة</th>
                <th>الوصف</th>
                <th class="num">المبلغ المعكوس</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($creditNote->postingBatch?->lines ?? [] as $line)
                <tr>
                    <td><strong>{{ $line->account_code }}</strong> — {{ $line->account?->name_ar }}</td>
                    <td>{{ $line->cost_center }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="num negative">{{ \App\Support\Money::formatMinor($line->amount_minor, $creditNote->currency, true) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" style="text-align: center;">لم تُرحّل حركات العكس بعد.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals-wrap">
        <tr>
            <td>الصافي المعكوس</td>
            <td class="num"><strong>{{ \App\Support\Money::formatMinor(-$creditNote->subtotal_minor, $creditNote->currency) }}</strong></td>
        </tr>
        <tr>
            <td>ضريبة القيمة المضافة المعكوسة</td>
            <td class="num"><strong>{{ \App\Support\Money::formatMinor(-$creditNote->vat_total_minor, $creditNote->currency) }}</strong></td>
        </tr>
        <tr class="totals-grand">
            <td>إجمالي الإشعار الدائن</td>
            <td class="num">{{ \App\Support\Money::formatMinor(-$creditNote->total_minor, $creditNote->currency) }}</td>
        </tr>
    </table>

    <div class="section-heading">التفسير المحاسبي للإشعار الدائن (مدين / دائن — إيضاحي للقراءة فقط)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>الحساب</th>
                <th>مركز التكلفة</th>
                <th class="num">مدين (Debit)</th>
                <th class="num">دائن (Credit)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($interpretation['entries'] as $entry)
                <tr>
                    <td><strong>{{ $entry['account_code'] }}</strong> — {{ $entry['account_name_ar'] }}</td>
                    <td>{{ $entry['cost_center'] }}</td>
                    <td class="num">{{ $entry['debit_minor'] > 0 ? \App\Support\Money::formatMinor($entry['debit_minor'], $creditNote->currency) : '—' }}</td>
                    <td class="num">{{ $entry['credit_minor'] > 0 ? \App\Support\Money::formatMinor($entry['credit_minor'], $creditNote->currency) : '—' }}</td>
                </tr>
            @endforeach
            <tr style="background-color: #f1f5f9; font-weight: bold;">
                <td colspan="2">الإجمالي (متوازن)</td>
                <td class="num">{{ \App\Support\Money::formatMinor($interpretation['total_debit_minor'], $creditNote->currency) }}</td>
                <td class="num">{{ \App\Support\Money::formatMinor($interpretation['total_credit_minor'], $creditNote->currency) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="notice-box">
        <strong>تنويه معماري:</strong> حركات الفاتورة الأصلية محفوظة بالكامل دون تعديل أو حذف. جدول المدين/الدائن أعلاه تمثيل محاسبي إيضاحي للقراءة فقط، ولا يتضمن هذا العرض التجريبي تكاملاً مع ZATCA.
    </div>
</body>
</html>
