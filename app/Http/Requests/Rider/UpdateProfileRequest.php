<?php

namespace App\Http\Requests\Rider;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth / approved / role:rider middleware protects the route
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'address'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim(preg_replace('/\s+/', ' ', $this->input($field)))]);
            }
        }
    }

    /** Only name, phone and address can be changed here. Email, role and status are never accepted. */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^(09|\+639)\d{9}$/'],
            'address' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid Philippine mobile number, for example 09171234567.',
            'address.required' => 'Please enter your home address.',
        ];
    }
}