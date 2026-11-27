@extends('layouts.app')

@section('title', 'دليل وحركات الحسابات')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-slate-900">دليل الحسابات وحركات دفتر الأستاذ الفرعي</h1>
        <p class="text-sm text-slate-600 mt-1">اختر أي حساب لاستعراض تفاصيل حركاته وتوزيعه حسب مراكز التكلفة والمستندات المصدرية.</p>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-slate-600">
                <tr>
                    <th class="px-5 py-3 text-right font-semibold">رقم الحساب</th>
                    <th class="px-5 py-3 text-right font-semibold">اسم الحساب</th>
                    <th class="px-5 py-3 text-right font-semibold">التصنيف</th>
                    <th class="px-5 py-3 text-right font-semibold">المعاملة</th>
                    <th class="px-5 py-3 text-center font-semibold">عدد الحركات</th>
                    <th class="px-5 py-3 text-left font-semibold">صافي الحركات</th>
                    <th class="px-5 py-3 text-center font-semibold">التفاصيل</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($accountSummaries as $row)
                    @php($acc = $row['account'])
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-5 py-3 font-mono font-bold text-slate-900">{{ $acc->code }}</td>
                        <td class="px-5 py-3">
                            <div class="font-semibold text-slate-900">{{ $acc->name_ar }}</div>
                            <div class="text-xs text-slate-500">{{ $acc->name_en }}</div>
                        </td>
                        <td class="px-5 py-3">{{ $acc->category->labelAr() }}</td>
                        <td class="px-5 py-3 text-xs">
                            @if ($acc->code === '1130')
                                <span class="px-2 py-0.5 rounded bg-indigo-100 text-indigo-800">للتفسير المحاسبي فقط (لا يُرحّل هنا)</span>
                            @elseif ($acc->is_passthrough_default)
                                <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-800">مبلغ عابر مستبعد من الإيرادات</span>
                            @elseif ($acc->code === '2170')
                                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800">يُولّد تلقائياً من الضريبة</span>
                            @else
                                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">حساب إيراد تشغيلي</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-center font-semibold">{{ $row['movement_count'] }}</td>
                        <td class="px-5 py-3 text-left font-bold {{ $row['net_minor'] < 0 ? 'text-rose-700' : 'text-slate-900' }}">
                            <span class="money">{{ \App\Support\Money::formatMinor($row['net_minor'], 'SAR') }}</span>
                        </td>
                        <td class="px-5 py-3 text-center">
                            <a href="{{ route('accounts.show', $acc->code) }}" class="text-emerald-700 hover:underline font-semibold text-xs">استعراض الحركات</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
