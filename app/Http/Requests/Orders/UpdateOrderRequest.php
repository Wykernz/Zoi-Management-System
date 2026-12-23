<?php

namespace App\Http\Requests\Orders;

use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Order|null $order */
        $order = $this->route('order');

        return $order !== null && ($this->user()?->can('update', $order) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Order $order */
        $order = $this->route('order');
        $canEditItems = in_array($order->status, [OrderStatus::Draft, OrderStatus::Pending], true);

        $rules = [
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
        ];

        if ($canEditItems) {
            $rules['items'] = ['required', 'array', 'min:1'];
            $rules['items.*.product_variant_id'] = ['required', 'integer', 'exists:product_variants,id'];
            $rules['items.*.quantity'] = ['required', 'integer', 'min:1', 'max:10000'];
            $rules['items.*.special_instructions'] = ['nullable', 'string', 'max:500'];
        }

        return $rules;
    }
}
