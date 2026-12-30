<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SyncPushRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'mutations' => ['required', 'array', 'max:200'],
            'mutations.*.idempotency_key' => ['required', 'string', 'max:100'],
            'mutations.*.entity' => ['required', 'string', 'max:60'],
            'mutations.*.action' => ['required', 'string', 'in:create,update,delete'],
            'mutations.*.id' => ['required', 'string', 'max:64'],
            'mutations.*.updated_at' => ['nullable', 'date'],
            'mutations.*.data' => ['nullable', 'array'],
            'pull_since' => ['nullable', 'date'],
            'include_pull' => ['nullable', 'boolean'],
        ];
    }
}
