<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class InvoicePolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Invoice $invoice): bool
    {
        return true;
    }

    public function create(?User $user): bool
    {
        return true;
    }

    public function issue(?User $user, Invoice $invoice): Response
    {
        return $invoice->isDraft()
            ? Response::allow()
            : Response::deny('لا يمكن إصدار فاتورة غير مسودة.');
    }

    public function createCreditNote(?User $user, Invoice $invoice): Response
    {
        if (! $invoice->isIssued()) {
            return Response::deny('يجب أن تكون الفاتورة مُصدرة قبل إنشاء إشعار دائن.');
        }

        if ($invoice->isCredited()) {
            return Response::deny('تم إصدار إشعار دائن كامل لهذه الفاتورة مسبقاً.');
        }

        return Response::allow();
    }

    public function delete(?User $user, Invoice $invoice): Response
    {
        return $invoice->isDraft()
            ? Response::allow()
            : Response::deny('لا يمكن حذف الفواتير المُصدرة حفاظاً على السجل المالي.');
    }
}
