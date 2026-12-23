<?php

namespace App\Http\Requests\Deliveries;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDeliveryStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Delivery|null $delivery */
        $delivery = $this->route('delivery');

        return $delivery !== null && ($this->user()?->can('updateStatus', $delivery) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(DeliveryStatus::class)],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
