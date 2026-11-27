<?php

namespace App\Enums;

enum AuditEventType: string
{
    case InvoiceCreated = 'invoice_created';
    case InvoiceIssued = 'invoice_issued';
    case CreditNoteCreated = 'credit_note_created';
    case CreditNoteIssued = 'credit_note_issued';
    case PostingBatchGenerated = 'posting_batch_generated';
    case PostingRejected = 'posting_rejected';
    case PostingVoided = 'posting_voided';
    case DuplicatePostingAttempt = 'duplicate_posting_attempt';
    case IdempotencyConflict = 'idempotency_conflict';

    public function labelAr(): string
    {
        return match ($this) {
            self::InvoiceCreated => 'إنشاء فاتورة',
            self::InvoiceIssued => 'إصدار فاتورة',
            self::CreditNoteCreated => 'إنشاء إشعار دائن',
            self::CreditNoteIssued => 'إصدار إشعار دائن',
            self::PostingBatchGenerated => 'إنشاء دفعة ترحيل مالي',
            self::PostingRejected => 'رفض ترحيل مالي',
            self::PostingVoided => 'إلغاء دفعة ترحيل مالي',
            self::DuplicatePostingAttempt => 'محاولة ترحيل مكررة',
            self::IdempotencyConflict => 'تعارض مفتاح عدم التكرار',
        };
    }
}
