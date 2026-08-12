<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VariantUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = $this->attributes->get('currentMembership')->tenant_id;
        $variant = $this->route('variant');

        return [
            'sku' => ['sometimes', 'string', 'max:255', Rule::unique('product_variants', 'sku')->where('tenant_id', $tenantId)->ignore($variant?->id)],
            'name' => ['nullable', 'string', 'max:255'],
            'price' => ['sometimes', 'integer', 'min:0'],
            'compare_at_price' => ['nullable', 'integer', 'min:0'],
            'stock_quantity' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'string', 'in:active,draft,archived'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
