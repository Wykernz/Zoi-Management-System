<?php

namespace App\Http\Requests\Fulfillment;

use Illuminate\Foundation\Http\FormRequest;

class ApproveFulfillmentExceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('fulfillment.approve_exception') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'exception_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}
