<?php

namespace App\Services;

use App\Enums\AuditEventType;
use App\Models\AuditLog;

class AuditTrailService
{
    /**
     * Keys that must never be persisted into audit metadata to prevent PII leakage.
     *
     * @var array<int, string>
     */
    private const array BLOCKED_KEYS = [
        'email',
        'phone',
        'mobile',
        'address',
        'vat_number',
        'tax_id',
        'password',
        'token',
        'secret',
        'iban',
        'customer_name',
    ];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        AuditEventType $eventType,
        string $entityType,
        int $entityId,
        array $metadata = [],
        string $actor = 'system',
    ): AuditLog {
        return AuditLog::query()->create([
            'event_type' => $eventType,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'actor' => $actor,
            'metadata' => $this->sanitizeMetadata($metadata),
            'occurred_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function sanitizeMetadata(array $metadata): array
    {
        $sanitized = [];

        foreach ($metadata as $key => $value) {
            if (in_array(strtolower((string) $key), self::BLOCKED_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeMetadata($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
