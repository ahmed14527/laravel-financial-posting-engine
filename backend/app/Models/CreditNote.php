<?php

namespace App\Models;

use App\Enums\CreditNoteStatus;
use App\Enums\PostingSourceType;
use App\Exceptions\ImmutableFinancialRecordException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CreditNote extends Model
{
    protected $fillable = [
        'credit_note_number',
        'invoice_id',
        'customer_id',
        'currency',
        'status',
        'reason',
        'issue_date',
        'issued_at',
        'subtotal_minor',
        'vat_total_minor',
        'total_minor',
    ];

    protected function casts(): array
    {
        return [
            'status' => CreditNoteStatus::class,
            'issue_date' => 'date',
            'issued_at' => 'datetime',
            'subtotal_minor' => 'integer',
            'vat_total_minor' => 'integer',
            'total_minor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $creditNote): void {
            if ($creditNote->status === CreditNoteStatus::Issued) {
                throw new ImmutableFinancialRecordException('Issued credit notes cannot be deleted.');
            }
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function postingBatch(): HasOne
    {
        return $this->hasOne(PostingBatch::class, 'source_id')
            ->where('source_type', PostingSourceType::CreditNote->value);
    }

    public function isDraft(): bool
    {
        return $this->status === CreditNoteStatus::Draft;
    }

    public function isIssued(): bool
    {
        return $this->status === CreditNoteStatus::Issued;
    }
}
