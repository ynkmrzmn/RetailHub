<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'sku' => ['sometimes', 'required', 'string', 'max:30', 'alpha_dash', Rule::unique('products', 'sku')->ignore($product)],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\d{8,14}$/', Rule::unique('products', 'barcode')->ignore($product)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'price' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999.99'],
            'cost' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['barcode.regex' => 'A barcode is 8 to 14 digits (EAN-8, EAN-13, UPC).'];
    }
}
