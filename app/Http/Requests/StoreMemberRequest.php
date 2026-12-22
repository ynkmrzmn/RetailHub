<?php

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;

class StoreMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Member::class);
    }

    /** Accept "012-345 6789" or "+6012..." and store plain digits such as 0123456789. */
    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => self::normalisePhone($this->input('phone'))]);
        }
    }

    public static function normalisePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        return str_starts_with($digits, '60') ? substr($digits, 1) : $digits;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^01\d{8,9}$/', 'unique:members,phone'],
            'email' => ['nullable', 'email', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a Malaysian mobile number, e.g. 012-345 6789.',
            'phone.unique' => 'This phone number is already registered to a member.',
        ];
    }
}
