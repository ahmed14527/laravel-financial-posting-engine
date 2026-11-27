<?php

namespace App\Http\Controllers;

use App\Services\FinancialDashboardService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(FinancialDashboardService $dashboardService): View
    {
        return view('dashboard', [
            'summary' => $dashboardService->summary(),
        ]);
    }
}
