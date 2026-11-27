<?php

namespace App\Models;

use App\Enums\PostingSourceType;
use App\Exceptions\ImmutableFinancialRecordException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostingLine extends Model
{
    protected $fillable = [
        'posting_batch_id',
        'invoice_id',
        'source_type',
        'source_id',
        'account_code',
        'amount_minor',
        'cost_center',
        'is_passthrough',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'posting_batch_id' => 'integer',
            'invoice_id' => 'integer',
            'source_type' => PostingSourceType::class,
            'source_id' => 'integer',
            'amount_minor' => 'integer',
            'is_passthrough' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new ImmutableFinancialRecordException('Posting lines are immutable and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new ImmutableFinancialRecordException('Posting lines are immutable and cannot be deleted.');
        });
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PostingBatch::class, 'posting_batch_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_code', 'code');
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class, 'source_id');
    }
}
