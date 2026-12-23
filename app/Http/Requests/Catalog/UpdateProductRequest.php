<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('products.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_available' => ['nullable', 'boolean'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:100'],
            'variants.*.price' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'variants.*.is_available' => ['nullable', 'boolean'],
            'variants.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];

        $submittedVariants = $this->input('variants', []);
        if (is_array($submittedVariants)) {
            foreach ($submittedVariants as $index => $variant) {
                $variantId = ! empty($variant['id']) ? (int) $variant['id'] : null;
                $uniqueSku = Rule::unique('product_variants', 'sku');
                if ($variantId) {
                    $uniqueSku = $uniqueSku->ignore($variantId);
                }

                $rules["variants.{$index}.sku"] = ['nullable', 'string', 'max:60', 'distinct', $uniqueSku];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'variants.min' => 'Please keep at least one product variant or size.',
            'variants.*.name.required' => 'Each variant needs a name (e.g., Box of 6, Medium Tray).',
            'variants.*.price.required' => 'Each variant needs a price.',
        ];
    }
}
