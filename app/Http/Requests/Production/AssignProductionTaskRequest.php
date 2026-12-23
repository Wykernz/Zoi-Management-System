<?php

namespace App\Http\Requests\Production;

use App\Models\ProductionTask;
use Illuminate\Foundation\Http\FormRequest;

class AssignProductionTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ProductionTask|null $task */
        $task = $this->route('task');

        return $task !== null && ($this->user()?->can('assign', $task) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
