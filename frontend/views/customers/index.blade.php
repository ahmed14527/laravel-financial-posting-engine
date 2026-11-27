@extends('layouts.app')

@section('title', 'العملاء')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-slate-900">إدارة العملاء</h1>
        <p class="text-sm text-slate-600 mt-1">قائمة العملاء المسجلين وإنشاء عميل جديد لربط الفواتير والإشعارات الدائنة.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 h-fit">
            <h2 class="font-bold text-slate-900 mb-4">إضافة عميل جديد</h2>
            <form method="POST" action="{{ route('customers.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="name" class="block text-sm font-medium text-slate-700 mb-1">اسم العميل *</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label for="vat_number" class="block text-sm font-medium text-slate-700 mb-1">الرقم الضريبي</label>
                    <input type="text" id="vat_number" name="vat_number" value="{{ old('vat_number') }}" placeholder="310XXXXXXXXX003"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label for="email" class="block text-sm font-medium text-slate-700 mb-1">البريد الإلكتروني</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label for="phone" class="block text-sm font-medium text-slate-700 mb-1">رقم الهاتف</label>
                    <input type="text" id="phone" name="phone" value="{{ old('phone') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label for="address" class="block text-sm font-medium text-slate-700 mb-1">العنوان</label>
                    <textarea id="address" name="address" rows="2"
                              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">{{ old('address') }}</textarea>
                </div>
                <button type="submit" class="w-full px-4 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold transition">
                    حفظ العميل
                </button>
            </form>
        </div>

        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="font-bold text-slate-900">قائمة العملاء ({{ $customers->total() }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-4 py-3 text-right font-semibold">الرمز</th>
                            <th class="px-4 py-3 text-right font-semibold">الاسم</th>
                            <th class="px-4 py-3 text-right font-semibold">الرقم الضريبي</th>
                            <th class="px-4 py-3 text-center font-semibold">الفواتير</th>
                            <th class="px-4 py-3 text-center font-semibold">الإشعارات الدائنة</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($customers as $customer)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-700">{{ $customer->code }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ $customer->name }}</div>
                                    @if ($customer->address)
                                        <div class="text-xs text-slate-500">{{ $customer->address }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ $customer->vat_number ?: '—' }}</td>
                                <td class="px-4 py-3 text-center font-semibold text-slate-800">{{ $customer->invoices_count }}</td>
                                <td class="px-4 py-3 text-center font-semibold text-slate-800">{{ $customer->credit_notes_count }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-slate-500">لا يوجد عملاء مسجلون بعد.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-slate-200">
                {{ $customers->links() }}
            </div>
        </div>
    </div>
@endsection
