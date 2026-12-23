<?php

namespace App\Http\Requests\Fulfillment;

use Illuminate\Foundation\Http\FormRequest;

class StoreFulfillmentCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('fulfillment.verify') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quantity_verified' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'quantity_missing' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'quantity_damaged' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'quantity_rejected' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
