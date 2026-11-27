<?php

namespace App\Models;

use App\Enums\TaxTreatment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    protected $fillable = [
        'invoice_id',
        'line_number',
        'description',
        'quantity',
        'unit_price_minor',
        'account_code',
        'cost_center',
        'is_passthrough',
        'tax_treatment',
        'vat_rate_bps',
        'net_amount_minor',
        'vat_amount_minor',
        'gross_amount_minor',
    ];

    protected function casts(): array
    {
        return [
            'line_number' => 'integer',
            'quantity' => 'integer',
            'unit_price_minor' => 'integer',
            'is_passthrough' => 'boolean',
            'tax_treatment' => TaxTreatment::class,
            'vat_rate_bps' => 'integer',
            'net_amount_minor' => 'integer',
            'vat_amount_minor' => 'integer',
            'gross_amount_minor' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_code', 'code');
    }
}
