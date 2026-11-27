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
            border-bottom: 2px solid #0f172a;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .title {
            font-size: 17pt;
            font-weight: bold;
            color: #0f172a;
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
        .badge-issued { background-color: #d1fae5; color: #065f46; }
        .badge-draft { background-color: #fef3c7; color: #92400e; }
        .badge-credited { background-color: #ffe4e6; color: #9f1239; }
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
        table.data-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .num {
            text-align: left;
            direction: ltr;
            white-space: nowrap;
        }
        .totals-wrap {
            width: 48%;
            margin-right: auto;
            border: 1px solid #cbd5e1;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .totals-wrap td {
            padding: 6px 10px;
            border-bottom: 1px solid #e2e8f0;
        }
        .totals-grand td {
            background-color: #ecfdf5;
            color: #065f46;
            font-weight: bold;
            font-size: 10.5pt;
            border-top: 2px solid #10b981;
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
        .small-muted {
            font-size: 8pt;
            color: #64748b;
        }
        .positive { color: #047857; font-weight: bold; }
        .negative { color: #be123c; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header-box">
        <table width="100%">
            <tr>
                <td style="text-align: right; vertical-align: top;">
                    <div class="title">فاتورة عميل</div>
                    <div class="subtitle">محرك الترحيل المالي — دفتر الأستاذ الفرعي التشغيلي المصنّف (Sub-Ledger)</div>
                </td>
                <td style="text-align: left; vertical-align: top;">
                    <div style="font-size: 13pt; font-weight: bold; direction: ltr;">{{ $invoice->invoice_number }}</div>
                    <div style="margin-top: 4px;">
                        <span class="badge {{ $invoice->isIssued() ? 'badge-issued' : 'badge-draft' }}">
                            {{ $invoice->status->labelAr() }}
                        </span>
                        @if ($invoice->isCredited())
                            <span class="badge badge-credited">{{ $invoice->credit_status->labelAr() }}</span>
                        @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-card">
                <div style="font-weight: bold; margin-bottom: 4px;">بيانات العميل</div>
                <div><strong>الاسم:</strong> {{ $invoice->customer->name }}</div>
                <div><strong>رمز العميل:</strong> <span style="direction: ltr;">{{ $invoice->customer->code }}</span></div>
                @if ($invoice->customer->vat_number)
                    <div><strong>الرقم الضريبي:</strong> <span style="direction: ltr;">{{ $invoice->customer->vat_number }}</span></div>
                @endif
                @if ($invoice->customer->address)
                    <div><strong>العنوان:</strong> {{ $invoice->customer->address }}</div>
                @endif
            </td>
            <td class="meta-card">
                <div style="font-weight: bold; margin-bottom: 4px;">تفاصيل المستند</div>
                <div><strong>رقم الفاتورة:</strong> <span style="direction: ltr;">{{ $invoice->invoice_number }}</span></div>
                <div><strong>تاريخ الفاتورة:</strong> {{ $invoice->issue_date?->format('Y-m-d') ?? '—' }}</div>
                <div><strong>تاريخ الاستحقاق:</strong> {{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</div>
                <div><strong>تاريخ الإصدار الفعلي:</strong> {{ $invoice->issued_at?->format('Y-m-d H:i') ?? 'لم تُصدر بعد' }}</div>
                <div><strong>العملة:</strong> {{ $invoice->currency }}</div>
            </td>
        </tr>
    </table>

    <div class="section-heading">بنود الفاتورة</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>#</th>
                <th>الوصف</th>
                <th>الحساب / المركز</th>
                <th>المعاملة الضريبية</th>
                <th class="num">الكمية</th>
                <th class="num">سعر الوحدة</th>
                <th class="num">الصافي</th>
                <th class="num">الضريبة</th>
                <th class="num">الإجمالي</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td>{{ $line->line_number }}</td>
                    <td>
                        {{ $line->description }}
                        @if ($line->is_passthrough)
                            <div class="small-muted">(مبلغ عابر — مستبعد من الإيرادات)</div>
                        @endif
                    </td>
                    <td>
                        <strong>{{ $line->account_code }}</strong> - {{ $line->account?->name_ar }}
                        <div class="small-muted">{{ $line->cost_center }}</div>
                    </td>
                    <td>
                        {{ $line->tax_treatment->labelAr() }}
                        <div class="small-muted">{{ \App\Support\Money::formatBpsAsPercent($line->vat_rate_bps) }}</div>
                    </td>
                    <td class="num">{{ $line->quantity }}</td>
                    <td class="num">{{ \App\Support\Money::formatMinor($line->unit_price_minor, $invoice->currency) }}</td>
                    <td class="num">{{ \App\Support\Money::formatMinor($line->net_amount_minor, $invoice->currency) }}</td>
                    <td class="num">{{ \App\Support\Money::formatMinor($line->vat_amount_minor, $invoice->currency) }}</td>
                    <td class="num"><strong>{{ \App\Support\Money::formatMinor($line->gross_amount_minor, $invoice->currency) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals-wrap">
        <tr>
            <td>الإجمالي قبل الضريبة</td>
            <td class="num"><strong>{{ \App\Support\Money::formatMinor($invoice->subtotal_minor, $invoice->currency) }}</strong></td>
        </tr>
        <tr>
            <td>ضريبة القيمة المضافة (ROUND_HALF_UP)</td>
            <td class="num"><strong>{{ \App\Support\Money::formatMinor($invoice->vat_total_minor, $invoice->currency) }}</strong></td>
        </tr>
        <tr class="totals-grand">
            <td>الإجمالي النهائي المستحق</td>
            <td class="num">{{ \App\Support\Money::formatMinor($invoice->total_minor, $invoice->currency) }}</td>
        </tr>
    </table>

    @if ($invoice->notes)
        <div style="margin-bottom: 10px; font-size: 9pt;">
            <strong>ملاحظات:</strong> {{ $invoice->notes }}
        </div>
    @endif

    @if ($invoice->postingBatches->isNotEmpty())
        <div class="section-heading">حركات دفتر الأستاذ الفرعي المُرحّلة (Persisted Sub-Ledger)</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>رقم الدفعة</th>
                    <th>المصدر</th>
                    <th>الحساب</th>
                    <th>مركز التكلفة</th>
                    <th class="num">المبلغ</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice->postingBatches as $batch)
                    @foreach ($batch->lines as $pLine)
                        <tr>
                            <td>{{ $batch->batch_number }}</td>
                            <td>{{ $batch->source_type->labelAr() }} (#{{ $batch->source_id }})</td>
                            <td>
                                <strong>{{ $pLine->account_code }}</strong> - {{ $pLine->account?->name_ar }}
                                @if ($pLine->is_passthrough)
                                    <span class="small-muted">[عابر]</span>
                                @endif
                            </td>
                            <td>{{ $pLine->cost_center }}</td>
                            <td class="num {{ $pLine->amount_minor < 0 ? 'negative' : 'positive' }}">
                                {{ \App\Support\Money::formatMinor($pLine->amount_minor, $invoice->currency, true) }}
                            </td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="section-heading">التفسير المحاسبي المكافئ (مدين / دائن — عرض إيضاحي للقراءة فقط)</div>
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
                    <td class="num">{{ $entry['debit_minor'] > 0 ? \App\Support\Money::formatMinor($entry['debit_minor'], $invoice->currency) : '—' }}</td>
                    <td class="num">{{ $entry['credit_minor'] > 0 ? \App\Support\Money::formatMinor($entry['credit_minor'], $invoice->currency) : '—' }}</td>
                </tr>
            @endforeach
            <tr style="background-color: #f1f5f9; font-weight: bold;">
                <td colspan="2">الإجمالي (متوازن)</td>
                <td class="num">{{ \App\Support\Money::formatMinor($interpretation['total_debit_minor'], $invoice->currency) }}</td>
                <td class="num">{{ \App\Support\Money::formatMinor($interpretation['total_credit_minor'], $invoice->currency) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="notice-box">
        <strong>تنويه معماري:</strong> هذا المستند صادر من نموذج دفتر الأستاذ الفرعي التشغيلي المصنّف (Categorized Sub-Ledger). جدول المدين/الدائن أعلاه إيضاحي للقراءة فقط، ولا يُخزّن حساب 1130 في جدول الحركات التشغيلية، ولا يتضمن هذا العرض التجريبي تكاملاً أو توقيعاً رقمياً مع ZATCA.
    </div>
</body>
</html>
