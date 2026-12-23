<?php

namespace App\Http\Requests\Orders;

use App\Enums\FulfillmentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('orders.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isNewCustomer = $this->input('customer_mode', 'existing') === 'new';

        return [
            'customer_mode' => ['required', Rule::in(['existing', 'new'])],
            'customer_id' => [$isNewCustomer ? 'nullable' : 'required', 'integer', 'exists:customers,id'],
            'new_customer_name' => [$isNewCustomer ? 'required' : 'nullable', 'string', 'max:150'],
            'new_customer_phone' => [$isNewCustomer ? 'required' : 'nullable', 'string', 'max:30'],
            'new_customer_email' => ['nullable', 'email', 'max:150'],
            'new_customer_address' => ['nullable', 'string', 'max:1000'],

            'fulfillment_type' => ['required', Rule::enum(FulfillmentType::class)],
            'requested_date' => ['required', 'date'],
            'requested_time' => ['nullable', 'date_format:H:i'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
            'recipient_name' => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'delivery_address' => ['required_if:fulfillment_type,delivery', 'nullable', 'string', 'max:1000'],

            'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'discount_reason' => ['nullable', 'string', 'max:255'],
            'special_instructions' => ['nullable', 'string', 'max:2000'],
            'confirm_immediately' => ['nullable', 'boolean'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.special_instructions' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => 'Please select an existing customer or switch to "New Customer".',
            'new_customer_name.required' => 'Please enter the new customer\'s name.',
            'new_customer_phone.required' => 'Please enter the new customer\'s contact number.',
            'delivery_address.required_if' => 'Delivery address is required when fulfillment type is Delivery.',
            'items.min' => 'Please add at least one product to the order.',
        ];
    }
}
