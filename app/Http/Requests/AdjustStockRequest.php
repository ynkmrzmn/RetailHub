<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdjustStockRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:0', 'max:100000'],   // physically counted quantity
            'reorder_level' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
