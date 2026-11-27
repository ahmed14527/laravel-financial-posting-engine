<?php

namespace App\Models;

use App\Enums\PostingBatchStatus;
use App\Enums\PostingSourceType;
use App\Exceptions\ImmutableFinancialRecordException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PostingBatch extends Model
{
    use SoftDeletes;

    private bool $allowAuditedVoid = false;

    protected $fillable = [
        'batch_number',
        'source_type',
        'source_id',
        'invoice_id',
        'status',
        'posted_at',
        'voided_at',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'source_type' => PostingSourceType::class,
            'source_id' => 'integer',
            'invoice_id' => 'integer',
            'status' => PostingBatchStatus::class,
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $batch): void {
            if (! $batch->allowAuditedVoid) {
                throw new ImmutableFinancialRecordException('Posted batches are immutable and cannot be directly updated.');
            }
        });

        static::deleting(function (self $batch): void {
            if (! $batch->allowAuditedVoid) {
                throw new ImmutableFinancialRecordException('Posted batches cannot be deleted outside an audited void workflow.');
            }
        });
    }

    /**
     * Explicit audited void/recovery hook (never exposed in normal UI).
     */
    public function markVoidedAudited(string $reason): void
    {
        $this->allowAuditedVoid = true;
        try {
            $this->status = PostingBatchStatus::Voided;
            $this->voided_at = now();
            $this->void_reason = $reason;
            $this->save();
            $this->delete();
        } finally {
            $this->allowAuditedVoid = false;
        }
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PostingLine::class)->orderBy('id');
    }

    public function sourceDocument(): Invoice|CreditNote|null
    {
        return match ($this->source_type) {
            PostingSourceType::Invoice => Invoice::find($this->source_id),
            PostingSourceType::CreditNote => CreditNote::find($this->source_id),
            default => null,
        };
    }

    public function totalAmountMinor(): int
    {
        return (int) $this->lines->sum('amount_minor');
    }
}
