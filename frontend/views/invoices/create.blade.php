@extends('layouts.app')

@section('title', 'إنشاء فاتورة جديدة')

@section('content')
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">إنشاء فاتورة جديدة (مسودة)</h1>
            <p class="text-sm text-slate-600 mt-1">
                يُعاد احتساب الصافي وضريبة القيمة المضافة على الخادم بالهللات الصحيحة وتقريب <code class="font-mono">ROUND_HALF_UP</code>.
            </p>
        </div>
        <a href="{{ route('invoices.index') }}" class="text-sm text-slate-600 hover:text-slate-900">← العودة للفواتير</a>
    </div>

    <form method="POST" action="{{ route('invoices.store') }}" id="invoice-form" class="space-y-6">
        @csrf

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label for="customer_id" class="block text-sm font-medium text-slate-700 mb-1">العميل *</label>
                <select id="customer_id" name="customer_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">اختر العميل...</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}" @selected(old('customer_id') == $customer->id)>
                            {{ $customer->code }} — {{ $customer->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="issue_date" class="block text-sm font-medium text-slate-700 mb-1">تاريخ الفاتورة</label>
                <input type="date" id="issue_date" name="issue_date" value="{{ old('issue_date', now()->toDateString()) }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="due_date" class="block text-sm font-medium text-slate-700 mb-1">تاريخ الاستحقاق</label>
                <input type="date" id="due_date" name="due_date" value="{{ old('due_date', now()->addDays(15)->toDateString()) }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="md:col-span-3">
                <label for="notes" class="block text-sm font-medium text-slate-700 mb-1">ملاحظات</label>
                <input type="text" id="notes" name="notes" value="{{ old('notes') }}" placeholder="ملاحظة اختيارية حول الفاتورة..."
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h2 class="font-bold text-slate-900">بنود الفاتورة وتوجيه الحسابات</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        يجب تحديد المعاملة الضريبية صراحةً لكل بند بما في ذلك البنود العابرة لحساب 2190.
                    </p>
                </div>
                <button type="button" id="add-line-btn" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold">
                    + إضافة بند
                </button>
            </div>

            <div class="p-5 space-y-4" id="lines-container">
                @php
                    $oldLines = old('lines', [
                        [
                            'description' => 'خدمات تطوير الأنظمة الخلفية (Backend Services)',
                            'quantity' => 1,
                            'unit_price' => '1000.00',
                            'account_code' => '4420',
                            'cost_center' => 'TECH-SERVICES',
                            'tax_treatment' => 'taxable',
                            'is_passthrough' => 0,
                        ],
                    ]);
                @endphp

                @foreach ($oldLines as $idx => $line)
                    <div class="line-row grid grid-cols-1 md:grid-cols-12 gap-3 p-4 rounded-lg border border-slate-200 bg-slate-50/50">
                        <div class="md:col-span-3">
                            <label class="block text-xs font-semibold text-slate-600 mb-1">وصف البند *</label>
                            <input type="text" name="lines[{{ $idx }}][description]" value="{{ $line['description'] ?? '' }}" required
                                   class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                        </div>
                        <div class="md:col-span-1">
                            <label class="block text-xs font-semibold text-slate-600 mb-1">الكمية *</label>
                            <input type="number" min="1" name="lines[{{ $idx }}][quantity]" value="{{ $line['quantity'] ?? 1 }}" required
                                   class="line-qty w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-slate-600 mb-1">سعر الوحدة (SAR) *</label>
                            <input type="text" name="lines[{{ $idx }}][unit_price]" value="{{ $line['unit_price'] ?? '1000.00' }}" required pattern="^\d+(?:\.\d{1,2})?$"
                                   class="line-price w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm font-mono">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-slate-600 mb-1">الحساب *</label>
                            <select name="lines[{{ $idx }}][account_code]" required class="line-account w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                                @foreach ($accounts as $account)
                                    <option value="{{ $account->code }}" data-passthrough="{{ $account->is_passthrough_default ? '1' : '0' }}" @selected(($line['account_code'] ?? '') === $account->code)>
                                        {{ $account->code }} — {{ $account->name_ar }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-slate-600 mb-1">المعاملة الضريبية *</label>
                            <select name="lines[{{ $idx }}][tax_treatment]" required class="line-tax w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                                @foreach ($taxTreatments as $treatment)
                                    <option value="{{ $treatment->value }}" @selected(($line['tax_treatment'] ?? 'taxable') === $treatment->value)>
                                        {{ $treatment->labelAr() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-slate-600 mb-1">مركز التكلفة *</label>
                            <div class="flex gap-1">
                                <select name="lines[{{ $idx }}][cost_center]" required class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs">
                                    @foreach ($costCenters as $code => $label)
                                        <option value="{{ $code }}" @selected(($line['cost_center'] ?? 'GENERAL') === $code)>{{ $code }} - {{ $label }}</option>
                                    @endforeach
                                </select>
                                <button type="button" class="remove-line-btn px-2 py-1 rounded bg-rose-100 text-rose-700 hover:bg-rose-200 text-xs font-bold" title="حذف البند">×</button>
                            </div>
                            <input type="hidden" name="lines[{{ $idx }}][is_passthrough]" value="{{ ($line['account_code'] ?? '') === '2190' ? '1' : '0' }}" class="line-passthrough-input">
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="px-5 py-4 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-4">
                <div class="text-xs text-slate-600">
                    معاينة تقريبية فورية (الحساب النهائي الملزم يتم على الخادم بالهللات الصحيحة):
                </div>
                <div class="flex flex-wrap gap-6 text-sm">
                    <div>الصافي: <strong id="preview-subtotal" class="money">SAR 0.00</strong></div>
                    <div>الضريبة ({{ \App\Support\Money::formatBpsAsPercent($defaultVatRateBps) }}): <strong id="preview-vat" class="money">SAR 0.00</strong></div>
                    <div class="text-emerald-700">الإجمالي: <strong id="preview-total" class="money">SAR 0.00</strong></div>
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('invoices.index') }}" class="px-5 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-semibold">إلغاء</a>
            <button type="submit" class="px-6 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition">
                حفظ كمسودة فاتورة
            </button>
        </div>
    </form>

    <template id="line-row-template">
        <div class="line-row grid grid-cols-1 md:grid-cols-12 gap-3 p-4 rounded-lg border border-slate-200 bg-slate-50/50">
            <div class="md:col-span-3">
                <label class="block text-xs font-semibold text-slate-600 mb-1">وصف البند *</label>
                <input type="text" name="lines[__IDX__][description]" required class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
            </div>
            <div class="md:col-span-1">
                <label class="block text-xs font-semibold text-slate-600 mb-1">الكمية *</label>
                <input type="number" min="1" name="lines[__IDX__][quantity]" value="1" required class="line-qty w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold text-slate-600 mb-1">سعر الوحدة (SAR) *</label>
                <input type="text" name="lines[__IDX__][unit_price]" value="100.00" required pattern="^\d+(?:\.\d{1,2})?$" class="line-price w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm font-mono">
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold text-slate-600 mb-1">الحساب *</label>
                <select name="lines[__IDX__][account_code]" required class="line-account w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                    @foreach ($accounts as $account)
                        <option value="{{ $account->code }}" data-passthrough="{{ $account->is_passthrough_default ? '1' : '0' }}">
                            {{ $account->code }} — {{ $account->name_ar }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold text-slate-600 mb-1">المعاملة الضريبية *</label>
                <select name="lines[__IDX__][tax_treatment]" required class="line-tax w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                    @foreach ($taxTreatments as $treatment)
                        <option value="{{ $treatment->value }}">{{ $treatment->labelAr() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold text-slate-600 mb-1">مركز التكلفة *</label>
                <div class="flex gap-1">
                    <select name="lines[__IDX__][cost_center]" required class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs">
                        @foreach ($costCenters as $code => $label)
                            <option value="{{ $code }}">{{ $code }} - {{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="button" class="remove-line-btn px-2 py-1 rounded bg-rose-100 text-rose-700 hover:bg-rose-200 text-xs font-bold" title="حذف البند">×</button>
                </div>
                <input type="hidden" name="lines[__IDX__][is_passthrough]" value="0" class="line-passthrough-input">
            </div>
        </div>
    </template>

    <script>
        (function () {
            const container = document.getElementById('lines-container');
            const template = document.getElementById('line-row-template');
            const addBtn = document.getElementById('add-line-btn');
            const vatRateBps = {{ $defaultVatRateBps }};
            let nextIdx = container.querySelectorAll('.line-row').length;

            function parseToMinor(str) {
                const clean = String(str || '').trim();
                const m = clean.match(/^(\d+)(?:\.(\d{1,2}))?$/);
                if (!m) return 0;
                const whole = parseInt(m[1], 10);
                const frac = parseInt((m[2] || '').padEnd(2, '0'), 10);
                return whole * 100 + frac;
            }

            function formatMinor(minor) {
                const whole = Math.floor(minor / 100);
                const frac = String(minor % 100).padStart(2, '0');
                return 'SAR ' + whole.toLocaleString('en-US') + '.' + frac;
            }

            function recalc() {
                let subtotal = 0;
                let vatTotal = 0;

                container.querySelectorAll('.line-row').forEach((row) => {
                    const qty = Math.max(0, parseInt(row.querySelector('.line-qty')?.value || '0', 10));
                    const priceMinor = parseToMinor(row.querySelector('.line-price')?.value);
                    const tax = row.querySelector('.line-tax')?.value;
                    const accountSel = row.querySelector('.line-account');
                    const ptInput = row.querySelector('.line-passthrough-input');

                    if (accountSel && ptInput) {
                        const opt = accountSel.options[accountSel.selectedIndex];
                        ptInput.value = opt?.dataset?.passthrough === '1' ? '1' : '0';
                    }

                    const net = qty * priceMinor;
                    let vat = 0;
                    if (tax === 'taxable' && net > 0) {
                        const num = net * vatRateBps;
                        const q = Math.floor(num / 10000);
                        const r = num % 10000;
                        vat = r * 2 >= 10000 ? q + 1 : q;
                    }

                    subtotal += net;
                    vatTotal += vat;
                });

                document.getElementById('preview-subtotal').textContent = formatMinor(subtotal);
                document.getElementById('preview-vat').textContent = formatMinor(vatTotal);
                document.getElementById('preview-total').textContent = formatMinor(subtotal + vatTotal);
            }

            addBtn.addEventListener('click', () => {
                const html = template.innerHTML.replaceAll('__IDX__', String(nextIdx++));
                container.insertAdjacentHTML('beforeend', html);
                recalc();
            });

            container.addEventListener('click', (e) => {
                if (e.target.classList.contains('remove-line-btn')) {
                    if (container.querySelectorAll('.line-row').length > 1) {
                        e.target.closest('.line-row').remove();
                        recalc();
                    }
                }
            });

            container.addEventListener('input', recalc);
            container.addEventListener('change', recalc);
            recalc();
        })();
    </script>
@endsection
