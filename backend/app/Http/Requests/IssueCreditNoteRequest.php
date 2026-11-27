<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IssueCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ];
    }

    public function resolvedIdempotencyKey(): ?string
    {
        $key = $this->header('Idempotency-Key') ?: $this->input('idempotency_key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }
}
