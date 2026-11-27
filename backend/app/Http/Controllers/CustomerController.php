<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Models\Customer;
use App\Services\DocumentNumberGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(): View
    {
        $customers = Customer::query()
            ->withCount(['invoices', 'creditNotes'])
            ->latest('id')
            ->paginate(15);

        return view('customers.index', [
            'customers' => $customers,
        ]);
    }

    public function store(StoreCustomerRequest $request, DocumentNumberGenerator $numberGenerator): RedirectResponse
    {
        $customer = Customer::query()->create([
            ...$request->validated(),
            'code' => $numberGenerator->nextCustomerCode(),
        ]);

        return redirect()
            ->route('customers.index')
            ->with('success', "تم إنشاء العميل ({$customer->code} - {$customer->name}) بنجاح.");
    }
}
