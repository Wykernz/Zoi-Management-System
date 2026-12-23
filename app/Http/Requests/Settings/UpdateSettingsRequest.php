<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('settings.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:150'],
            'business_phone' => ['nullable', 'string', 'max:50'],
            'business_address' => ['nullable', 'string', 'max:500'],
            'currency_symbol' => ['required', 'string', 'max:10'],
            'order_reference_prefix' => ['required', 'alpha_num', 'max:10'],
            'default_delivery_fee' => ['required', 'numeric', 'min:0', 'max:99999.99'],
            'order_staff_max_discount_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'production_auto_queue_trigger' => ['required', Rule::in(['on_confirmation', 'on_down_payment'])],
            'delivery_require_full_payment' => ['nullable', 'boolean'],
        ];
    }
}
