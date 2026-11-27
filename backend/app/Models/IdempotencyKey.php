<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IdempotencyKey extends Model
{
    protected $fillable = [
        'idempotency_key',
        'operation',
        'request_hash',
        'status',
        'response_code',
        'response_body',
        'resource_type',
        'resource_id',
        'locked_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'response_code' => 'integer',
            'response_body' => 'array',
            'resource_id' => 'integer',
            'locked_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
