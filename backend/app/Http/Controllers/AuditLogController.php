<?php

namespace App\Http\Controllers;

use App\Enums\AuditEventType;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $eventType = $request->string('event_type')->toString();

        $logs = AuditLog::query()
            ->when(
                AuditEventType::tryFrom($eventType) !== null,
                fn ($q) => $q->where('event_type', $eventType)
            )
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('audit-logs.index', [
            'logs' => $logs,
            'eventTypes' => AuditEventType::cases(),
            'selectedEventType' => $eventType,
        ]);
    }
}
