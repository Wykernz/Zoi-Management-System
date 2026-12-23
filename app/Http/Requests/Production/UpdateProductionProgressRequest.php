<?php

namespace App\Http\Requests\Production;

use App\Enums\ProductionStatus;
use App\Models\ProductionTask;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductionProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ProductionTask|null $task */
        $task = $this->route('task');

        return $task !== null && ($this->user()?->can('updateProgress', $task) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ProductionStatus::class)],
            'quantity_started_delta' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'quantity_completed_delta' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'quantity_rejected_delta' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
