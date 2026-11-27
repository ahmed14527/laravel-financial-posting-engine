<?php

namespace App\Http\Controllers;

use App\Enums\PostingSourceType;
use App\Models\Account;
use App\Models\PostingBatch;
use App\Models\PostingLine;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PostingController extends Controller
{
    public function index(Request $request): View
    {
        $sourceType = $request->string('source_type')->toString();
        $accountCode = $request->string('account_code')->toString();
        $costCenter = $request->string('cost_center')->toString();
        $passthrough = $request->string('passthrough')->toString();

        $batches = PostingBatch::query()
            ->with(['invoice.customer', 'lines.account'])
            ->when(
                in_array($sourceType, [PostingSourceType::Invoice->value, PostingSourceType::CreditNote->value], true),
                fn ($q) => $q->where('source_type', $sourceType)
            )
            ->latest('id')
            ->paginate(10, ['*'], 'batches_page')
            ->withQueryString();

        $movements = PostingLine::query()
            ->with(['account', 'batch', 'invoice.customer'])
            ->when(
                in_array($sourceType, [PostingSourceType::Invoice->value, PostingSourceType::CreditNote->value], true),
                fn ($q) => $q->where('source_type', $sourceType)
            )
            ->when($accountCode !== '', fn ($q) => $q->where('account_code', $accountCode))
            ->when($costCenter !== '', fn ($q) => $q->where('cost_center', $costCenter))
            ->when($passthrough === '1', fn ($q) => $q->where('is_passthrough', true))
            ->when($passthrough === '0', fn ($q) => $q->where('is_passthrough', false))
            ->latest('id')
            ->paginate(20, ['*'], 'lines_page')
            ->withQueryString();

        return view('postings.index', [
            'batches' => $batches,
            'movements' => $movements,
            'accounts' => Account::query()->orderBy('code')->get(),
            'costCenters' => config('financial.cost_centers', []),
            'filters' => [
                'source_type' => $sourceType,
                'account_code' => $accountCode,
                'cost_center' => $costCenter,
                'passthrough' => $passthrough,
            ],
        ]);
    }
}
