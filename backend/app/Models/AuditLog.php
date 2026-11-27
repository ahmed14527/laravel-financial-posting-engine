<?php

namespace App\Models;

use App\Enums\AuditEventType;
use App\Exceptions\ImmutableFinancialRecordException;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'event_type',
        'entity_type',
        'entity_id',
        'actor',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => AuditEventType::class,
            'entity_id' => 'integer',
            'metadata' => 'array',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new ImmutableFinancialRecordException('Audit logs are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new ImmutableFinancialRecordException('Audit logs are append-only and cannot be deleted.');
        });
    }
}
