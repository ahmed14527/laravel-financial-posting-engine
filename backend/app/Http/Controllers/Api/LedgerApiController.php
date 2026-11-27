<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerRequest;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\PostingBatch;
use App\Models\PostingLine;
use App\Services\DocumentNumberGenerator;
use App\Services\FinancialDashboardService;
use Illuminate\Http\JsonResponse;

class LedgerApiController extends Controller
{
    public function dashboard(FinancialDashboardService $dashboardService): JsonResponse
    {
        $summary = $dashboardService->summary();

        return response()->json([
            'data' => [
                'currency' => $summary['currency'],
                'issued_invoices_count' => $summary['issued_invoices_count'],
                'issued_invoices_total_minor' => $summary['issued_invoices_total_minor'],
                'issued_credit_notes_count' => $summary['issued_credit_notes_count'],
                'issued_credit_notes_total_minor' => $summary['issued_credit_notes_total_minor'],
                'net_revenue_minor' => $summary['net_revenue_minor'],
                'output_vat_minor' => $summary['output_vat_minor'],
                'owner_payables_minor' => $summary['owner_payables_minor'],
            ],
        ]);
    }

    public function customers(): JsonResponse
    {
        return response()->json([
            'data' => Customer::query()->latest('id')->get(),
        ]);
    }

    public function storeCustomer(StoreCustomerRequest $request, DocumentNumberGenerator $numberGenerator): JsonResponse
    {
        $customer = Customer::query()->create([
            ...$request->validated(),
            'code' => $numberGenerator->nextCustomerCode(),
        ]);

        return response()->json(['data' => $customer], 201);
    }

    public function postings(): JsonResponse
    {
        return response()->json(
            PostingBatch::query()
                ->with(['invoice', 'lines.account'])
                ->latest('id')
                ->paginate(20)
        );
    }

    public function accountMovements(string $accountCode): JsonResponse
    {
        $account = Account::query()->where('code', $accountCode)->firstOrFail();
        $movements = PostingLine::query()
            ->where('account_code', $account->code)
            ->with(['batch', 'invoice'])
            ->latest('id')
            ->paginate(25);

        return response()->json([
            'account' => $account,
            'net_balance_minor' => (int) PostingLine::query()->where('account_code', $account->code)->sum('amount_minor'),
            'movements' => $movements,
        ]);
    }

    public function auditLogs(): JsonResponse
    {
        return response()->json(
            AuditLog::query()->latest('id')->paginate(30)
        );
    }
}
