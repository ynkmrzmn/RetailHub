<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The client only sends product IDs and quantities. Prices, discounts and
 * totals are worked out on the server so they cannot be tampered with.
 */
class CheckoutRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'member_id' => ['nullable', 'integer', 'exists:members,id'],
            'redeem_points' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'The cart is empty.',
            'items.*.quantity.min' => 'Each item needs a quantity of at least 1.',
        ];
    }
}
