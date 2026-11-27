<?php

namespace App\Models;

use App\Enums\InvoiceCreditStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PostingSourceType;
use App\Exceptions\ImmutableFinancialRecordException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    protected $fillable = [
        'invoice_number',
        'customer_id',
        'currency',
        'status',
        'credit_status',
        'issue_date',
        'due_date',
        'issued_at',
        'subtotal_minor',
        'vat_total_minor',
        'total_minor',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'credit_status' => InvoiceCreditStatus::class,
            'issue_date' => 'date',
            'due_date' => 'date',
            'issued_at' => 'datetime',
            'subtotal_minor' => 'integer',
            'vat_total_minor' => 'integer',
            'total_minor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $invoice): void {
            if ($invoice->status === InvoiceStatus::Issued) {
                throw new ImmutableFinancialRecordException('Issued invoices cannot be deleted.');
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('line_number');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->latest('id');
    }

    public function postingBatches(): HasMany
    {
        return $this->hasMany(PostingBatch::class)->orderBy('posted_at');
    }

    public function invoicePostingBatch(): HasOne
    {
        return $this->hasOne(PostingBatch::class, 'source_id')
            ->where('source_type', PostingSourceType::Invoice->value);
    }

    public function postingLines(): HasMany
    {
        return $this->hasMany(PostingLine::class)->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === InvoiceStatus::Draft;
    }

    public function isIssued(): bool
    {
        return $this->status === InvoiceStatus::Issued;
    }

    public function isCredited(): bool
    {
        return $this->credit_status === InvoiceCreditStatus::Credited;
    }

    public function canBeCredited(): bool
    {
        return $this->isIssued() && ! $this->isCredited();
    }
}
