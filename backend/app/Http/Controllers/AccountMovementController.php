<?php

namespace App\Http\Controllers;

use App\Enums\PostingBatchStatus;
use App\Models\Account;
use App\Models\PostingLine;
use App\Services\FinancialDashboardService;
use Illuminate\View\View;

class AccountMovementController extends Controller
{
    public function index(FinancialDashboardService $dashboardService): View
    {
        return view('accounts.index', [
            'accountSummaries' => $dashboardService->accountBalances(),
        ]);
    }

    public function show(string $accountCode): View
    {
        $account = Account::query()->where('code', $accountCode)->firstOrFail();

        $movements = PostingLine::query()
            ->where('account_code', $account->code)
            ->whereHas('batch', fn ($q) => $q->where('status', PostingBatchStatus::Posted->value))
            ->with(['batch', 'invoice.customer'])
            ->latest('id')
            ->paginate(25);

        $netBalanceMinor = (int) PostingLine::query()
            ->where('account_code', $account->code)
            ->whereHas('batch', fn ($q) => $q->where('status', PostingBatchStatus::Posted->value))
            ->sum('amount_minor');

        $byCostCenter = PostingLine::query()
            ->selectRaw('cost_center, SUM(amount_minor) as total_minor, COUNT(*) as count_lines')
            ->where('account_code', $account->code)
            ->whereHas('batch', fn ($q) => $q->where('status', PostingBatchStatus::Posted->value))
            ->groupBy('cost_center')
            ->orderBy('cost_center')
            ->get();

        return view('accounts.show', [
            'account' => $account,
            'movements' => $movements,
            'netBalanceMinor' => $netBalanceMinor,
            'byCostCenter' => $byCostCenter,
        ]);
    }
}
