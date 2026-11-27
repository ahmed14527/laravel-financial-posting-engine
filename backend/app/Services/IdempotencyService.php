<?php

namespace App\Services;

use App\Enums\AuditEventType;
use App\Exceptions\IdempotencyConflictException;
use App\Models\IdempotencyKey;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class IdempotencyService
{
    public function __construct(
        private readonly AuditTrailService $auditTrailService,
    ) {}

    /**
     * Execute an operation idempotently under a unique Idempotency-Key.
     *
     * - Same key + same payload fingerprint => returns stored original response without re-running callback.
     * - Same key + different payload fingerprint => throws IdempotencyConflictException (HTTP 409).
     * - Concurrent requests with the same key => PostgreSQL unique index serializes the second request
     *   until the first commits, then savepoint recovery cleanly replays the stored response.
     *
     * @param  array<string, mixed>  $payloadFingerprint
     * @param  callable(): array{status_code: int, body: array<string, mixed>, resource_type?: ?string, resource_id?: ?int}  $callback
     * @return array{status_code: int, body: array<string, mixed>, replayed: bool}
     */
    public function execute(
        string $idempotencyKey,
        string $operation,
        array $payloadFingerprint,
        callable $callback,
        string $actor = 'system',
    ): array {
        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '') {
            $result = $callback();

            return [
                'status_code' => $result['status_code'],
                'body' => $result['body'],
                'replayed' => false,
            ];
        }

        $requestHash = $this->computeHash($operation, $payloadFingerprint);
        $conflictMetadata = null;

        try {
            return DB::transaction(function () use (
                $cleanKey,
                $operation,
                $requestHash,
                $callback,
                &$conflictMetadata,
            ): array {
                $reserved = $this->tryReserveKey($cleanKey, $operation, $requestHash);

                if (! $reserved instanceof IdempotencyKey) {
                    // Key already exists (or concurrent request just committed it).
                    /** @var IdempotencyKey $existing */
                    $existing = IdempotencyKey::query()
                        ->where('idempotency_key', $cleanKey)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (! hash_equals($existing->request_hash, $requestHash) || $existing->operation !== $operation) {
                        $conflictMetadata = [
                            'idempotency_key' => $cleanKey,
                            'expected_operation' => $existing->operation,
                            'attempted_operation' => $operation,
                            'resource_type' => $existing->resource_type,
                            'resource_id' => $existing->resource_id,
                        ];

                        throw new IdempotencyConflictException(
                            'Idempotency-Key has already been used with a different request payload or target resource.'
                        );
                    }

                    if ($existing->status === 'completed') {
                        return [
                            'status_code' => $existing->response_code ?? 200,
                            'body' => $existing->response_body ?? [],
                            'replayed' => true,
                        ];
                    }

                    // If previous attempt failed and left a non-completed record, re-execute safely under lock.
                    $reserved = $existing;
                }

                $result = $callback();

                $reserved->update([
                    'status' => 'completed',
                    'response_code' => $result['status_code'],
                    'response_body' => $result['body'],
                    'resource_type' => $result['resource_type'] ?? null,
                    'resource_id' => $result['resource_id'] ?? null,
                    'completed_at' => now(),
                ]);

                return [
                    'status_code' => $result['status_code'],
                    'body' => $result['body'],
                    'replayed' => false,
                ];
            }, attempts: 3);
        } catch (IdempotencyConflictException $e) {
            if ($conflictMetadata !== null) {
                $this->auditTrailService->record(
                    eventType: AuditEventType::IdempotencyConflict,
                    entityType: (string) ($conflictMetadata['resource_type'] ?? 'idempotency_key'),
                    entityId: (int) ($conflictMetadata['resource_id'] ?? 0),
                    metadata: $conflictMetadata,
                    actor: $actor,
                );
            }

            throw $e;
        }
    }

    /**
     * Compute deterministic SHA-256 hash of operation + canonicalized payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public function computeHash(string $operation, array $payload): string
    {
        $normalized = $this->canonicalize($payload);

        return hash('sha256', json_encode([
            'operation' => $operation,
            'payload' => $normalized,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Attempt to reserve a new idempotency key inside a PostgreSQL SAVEPOINT.
     * Returns null when the key already exists (23505 unique constraint violation).
     */
    private function tryReserveKey(string $key, string $operation, string $requestHash): ?IdempotencyKey
    {
        try {
            return DB::transaction(function () use ($key, $operation, $requestHash): IdempotencyKey {
                return IdempotencyKey::query()->create([
                    'idempotency_key' => $key,
                    'operation' => $operation,
                    'request_hash' => $requestHash,
                    'status' => 'processing',
                    'locked_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException|QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * @param  array<string|int, mixed>  $data
     * @return array<string|int, mixed>
     */
    private function canonicalize(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->canonicalize($value);
            }
        }

        return $data;
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            || (string) $e->getCode() === '23505'
            || ($e->errorInfo[0] ?? null) === '23505'
            || (string) ($e->errorInfo[1] ?? '') === '1062';
    }
}
