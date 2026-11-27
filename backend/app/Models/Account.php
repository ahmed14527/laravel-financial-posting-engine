<?php

namespace App\Models;

use App\Enums\AccountCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'code',
        'name_en',
        'name_ar',
        'category',
        'is_passthrough_default',
        'is_selectable_for_invoice_line',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'category' => AccountCategory::class,
            'is_passthrough_default' => 'boolean',
            'is_selectable_for_invoice_line' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function postingLines(): HasMany
    {
        return $this->hasMany(PostingLine::class, 'account_code', 'code');
    }

    public function invoiceLines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class, 'account_code', 'code');
    }

    public function displayLabel(): string
    {
        return "{$this->code} – {$this->name_ar}";
    }

    public function displayLabelEn(): string
    {
        return "{$this->code} – {$this->name_en}";
    }
}
