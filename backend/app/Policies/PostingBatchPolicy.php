<?php

namespace App\Policies;

use App\Models\PostingBatch;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PostingBatchPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, PostingBatch $batch): bool
    {
        return true;
    }

    public function update(?User $user, PostingBatch $batch): Response
    {
        return Response::deny('دفعات الترحيل المالي غير قابلة للتعديل بعد إنشائها.');
    }

    public function delete(?User $user, PostingBatch $batch): Response
    {
        return Response::deny('لا يسمح بحذف دفعات الترحيل المالي عبر الواجهة الاعتيادية.');
    }
}
