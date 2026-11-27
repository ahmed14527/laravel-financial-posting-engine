@extends('layouts.app')

@section('title', 'سجل التدقيق')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">سجل التدقيق المالي (Audit Trail)</h1>
            <p class="text-sm text-slate-600 mt-1">
                سجل إلحاقي فقط (Append-Only) لجميع العمليات المالية، مع تنقية البيانات الحساسة للعملاء تلقائياً.
            </p>
        </div>

        <form method="GET" action="{{ route('audit-logs.index') }}" class="flex items-center gap-2">
            <select name="event_type" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                <option value="">كل الأحداث</option>
                @foreach ($eventTypes as $type)
                    <option value="{{ $type->value }}" @selected($selectedEventType === $type->value)>
                        {{ $type->labelAr() }} ({{ $type->value }})
                    </option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 rounded-lg bg-slate-900 text-white text-xs font-semibold">تصفية</button>
        </form>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-right font-semibold">الحدث</th>
                        <th class="px-4 py-3 text-right font-semibold">الكيان</th>
                        <th class="px-4 py-3 text-right font-semibold">الفاعل</th>
                        <th class="px-4 py-3 text-right font-semibold">البيانات الوصفية (بدون PII)</th>
                        <th class="px-4 py-3 text-right font-semibold">التوقيت</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900">{{ $log->event_type->labelAr() }}</div>
                                <div class="text-[11px] font-mono text-slate-400">{{ $log->event_type->value }}</div>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-700">{{ $log->entity_type }} #{{ $log->entity_id }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ $log->actor }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-600 max-w-md break-all">
                                {{ json_encode($log->metadata, JSON_UNESCAPED_UNICODE) }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ $log->occurred_at->format('Y-m-d H:i:s') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-slate-500">لا توجد سجلات تدقيق مطابقة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3 border-t border-slate-200">{{ $logs->links() }}</div>
    </div>
@endsection
