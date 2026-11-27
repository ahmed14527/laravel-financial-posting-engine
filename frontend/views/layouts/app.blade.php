<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'محرك الترحيل المالي') — Financial Posting Engine</title>
    @vite(['css/app.css', 'js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased min-h-screen flex flex-col">
    <header class="bg-slate-900 text-white border-b border-slate-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-4 py-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-emerald-500/20 border border-emerald-400/30 flex items-center justify-center text-emerald-300 font-bold text-lg">
                        م
                    </div>
                    <div>
                        <a href="{{ route('dashboard') }}" class="text-lg font-bold tracking-tight hover:text-emerald-300 transition">
                            محرك الترحيل المالي
                        </a>
                        <p class="text-xs text-slate-400">
                            دفتر أستاذ فرعي تشغيلي مصنّف (Categorized Operational Sub-Ledger) · العملة: {{ config('financial.currency', 'SAR') }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <span class="px-2.5 py-1 rounded-full bg-slate-800 border border-slate-700 text-slate-300">
                        ضريبة القيمة المضافة الافتراضية: {{ \App\Support\Money::formatBpsAsPercent((int) config('financial.default_vat_rate_bps', 1500)) }}
                    </span>
                    <span class="px-2.5 py-1 rounded-full bg-amber-500/15 border border-amber-400/30 text-amber-200">
                        عرض تجريبي — بدون تكامل ZATCA
                    </span>
                </div>
            </div>

            <nav class="flex flex-wrap gap-1 pb-3 text-sm" aria-label="التنقل الرئيسي">
                @php
                    $navItems = [
                        ['route' => 'dashboard', 'label' => 'لوحة التحكم', 'active' => request()->routeIs('dashboard')],
                        ['route' => 'customers.index', 'label' => 'العملاء', 'active' => request()->routeIs('customers.*')],
                        ['route' => 'invoices.index', 'label' => 'الفواتير', 'active' => request()->routeIs('invoices.*')],
                        ['route' => 'credit-notes.index', 'label' => 'الإشعارات الدائنة', 'active' => request()->routeIs('credit-notes.*')],
                        ['route' => 'postings.index', 'label' => 'سجل الترحيل', 'active' => request()->routeIs('postings.*')],
                        ['route' => 'accounts.index', 'label' => 'حركات الحسابات', 'active' => request()->routeIs('accounts.*')],
                        ['route' => 'accounting-interpretation.index', 'label' => 'التفسير المحاسبي (مدين/دائن)', 'active' => request()->routeIs('accounting-interpretation.*')],
                        ['route' => 'audit-logs.index', 'label' => 'سجل التدقيق', 'active' => request()->routeIs('audit-logs.*')],
                    ];
                @endphp
                @foreach ($navItems as $item)
                    <a
                        href="{{ route($item['route']) }}"
                        class="px-3 py-1.5 rounded-md font-medium transition {{ $item['active'] ? 'bg-emerald-600 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                    >
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>
        </div>
    </header>

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6">
        @if (session('success'))
            <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                {{ session('error') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <p class="font-semibold mb-1">يرجى مراجعة الأخطاء التالية:</p>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="border-t border-slate-200 bg-white mt-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 text-xs text-slate-500 flex flex-wrap justify-between gap-2">
            <span>محرك الترحيل المالي — نموذج معماري لدفتر الأستاذ الفرعي التشغيلي المصنّف (Sub-Ledger)</span>
            <span>الحسابات النقدية بالهللات الصحيحة (Integer Minor Units) · تقريب ROUND_HALF_UP · MySQL 8.0 InnoDB</span>
        </div>
    </footer>
</body>
</html>
