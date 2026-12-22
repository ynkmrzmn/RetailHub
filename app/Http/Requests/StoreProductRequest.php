<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Product::class);
    }

    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:30', 'alpha_dash', 'unique:products,sku'],
            'barcode' => ['nullable', 'string', 'max:20', 'regex:/^\d{8,14}$/', 'unique:products,barcode'],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999.99'],
            'cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999.99'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['barcode.regex' => 'A barcode is 8 to 14 digits (EAN-8, EAN-13, UPC).'];
    }
}
