<?php

namespace App\Policies;

use App\Models\CreditNote;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CreditNotePolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, CreditNote $creditNote): bool
    {
        return true;
    }

    public function issue(?User $user, CreditNote $creditNote): Response
    {
        return $creditNote->isDraft()
            ? Response::allow()
            : Response::deny('الإشعار الدائن مُصدر بالفعل.');
    }

    public function delete(?User $user, CreditNote $creditNote): Response
    {
        return Response::deny('لا يمكن حذف الإشعارات الدائنة المسجلة في السجل المالي.');
    }
}
